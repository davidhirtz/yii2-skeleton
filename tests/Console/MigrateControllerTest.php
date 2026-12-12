<?php

declare(strict_types=1);

namespace Hirtz\Skeleton\Tests\Console;

use Hirtz\Skeleton\Console\Application;
use Hirtz\Skeleton\Console\Controllers\MigrateController;
use Hirtz\Skeleton\Helpers\FileHelper;
use Hirtz\Skeleton\Models\User;
use Hirtz\Skeleton\Test\TestCase;
use Hirtz\Skeleton\Test\Traits\StdOutBufferControllerTrait;
use Override;
use Yii;
use yii\console\Exception;
use yii\console\ExitCode;
use yii\db\Migration;

class MigrateControllerTest extends TestCase
{
    protected string $applicationClass = Application::class;

    private string $configPath = '@runtime/config';

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        FileHelper::createDirectory($this->configPath);
    }

    #[\Override]
    protected function tearDown(): void
    {
        FileHelper::removeDirectory($this->configPath);
        parent::tearDown();
    }

    public function testActionUp(): void
    {
        $controller = $this->createMigrationController();
        $controller->runAction('up');

        self::assertStringContainsString('No new migrations found. Your system is up-to-date.', $controller->flushStdOutBuffer());
    }

    public function testActionUpWithoutUserTable(): void
    {
        $db = Application::current()->getDb();
        $tablePrefix = $db->tablePrefix;
        $db->tablePrefix = 'zz_';

        try {
            $controller = $this->createMigrationController();
            $controller->migrationTable = $tablePrefix . 'migration';

            self::assertSame(ExitCode::OK, $controller->runAction('up'));
        } finally {
            $db->tablePrefix = $tablePrefix;
        }
    }

    public function testAMigrationInvalidatesTheRbacCache(): void
    {
        $auth = Yii::$app->getAuthManager();
        $auth->loadFromCache();
        self::assertNotFalse(Yii::$app->getCache()->get($auth->cacheKey));

        $controller = $this->createMigrationController();
        $controller->skipBackup = true;
        self::assertTrue($controller->applyMigration(RbacCacheTestMigration::class));

        self::assertFalse(Yii::$app->getCache()->get($auth->cacheKey));
    }

    /**
     * A deployment migrates unattended: a backup that failed must stop it rather than pass unnoticed.
     */
    public function testAFailedBackupStopsTheMigration(): void
    {
        $db = Application::current()->getDb();
        $username = $db->username;
        $db->username = 'zz-no-such-user';

        try {
            $controller = $this->createMigrationController();
            $controller->interactive = false;
            $controller->skipBackup = false;

            $backups = $db->getBackups();

            self::assertFalse($controller->applyMigration(RbacCacheTestMigration::class));
            self::assertStringContainsString('The database backup failed.', $controller->flushStdOutBuffer());
            self::assertSame($backups, $db->getBackups());
        } finally {
            $db->username = $username;
        }
    }

    public function testFreshBacksUpBeforeDroppingTheTables(): void
    {
        $controller = $this->createMigrationController();
        $controller->skipBackup = false;
        $controller->confirmFresh = true;
        $controller->backupExitCode = ExitCode::UNSPECIFIED_ERROR;

        try {
            $controller->runAction('fresh');
            self::fail('The tables were dropped without a backup.');
        } catch (Exception) {
        }

        self::assertStringContainsString('Pass --skipBackup', $controller->flushStdOutBuffer());
        self::assertNotNull(Application::current()->getDb()->getTableSchema(User::tableName(), true));
    }

    public function testAnUnresolvableMigrationNamespaceIsDropped(): void
    {
        Application::current()->setMigrationNamespace('Nowhere\\Migrations');

        $controller = $this->createMigrationController();
        $controller->runAction('new');

        self::assertNotContains('Nowhere\\Migrations', $controller->migrationNamespaces);
        self::assertContains('Hirtz\\Skeleton\\Migrations', $controller->migrationNamespaces);
        self::assertStringContainsString('No new migrations found.', $controller->flushStdOutBuffer());
    }

    public function testActionUpWithoutDsn(): void
    {
        $controller = $this->createMigrationController();
        $controller->resetDbCredentials();

        $controller->interactive = false;

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Database connection not configured.');
        $controller->runAction('up');
    }

    public function testActionBackupAndRestore(): void
    {
        $controller = $this->createMigrationController();
        $controller->runAction('backup');

        $stdout = $controller->flushStdOutBuffer();
        self::assertStringContainsString('Backing up database ... done', $stdout);

        $backups = Application::current()->getDb()->getBackups();
        self::assertNotEmpty($backups);

        $filename = $backups[0];

        // The restore drops and recreates every table through the `mysql` client, which needs an exclusive
        // metadata lock on each of them — and the test transaction holds a shared one on every table it has
        // read, `migration` among them since `beforeAction()` reads the history. Without the rollback the
        // restore waits out `Connection::$lockWaitTimeout` and then fails. `tearDown()` notices the ended
        // transaction and unloads the fixtures by hand.
        $db = Application::current()->getDb();
        $db->getTransaction()?->rollBack();

        // A table a failed migration created after the backup must not survive the restore
        $db->createCommand()->createTable('restore_scratch', ['id' => 'pk'])->execute();

        try {
            $controller->runAction('restore');
            $stdout = $controller->flushStdOutBuffer();

            self::assertStringContainsString(basename((string) $filename), $stdout);
            self::assertStringContainsString('Dropping restore_scratch, created after the backup', $stdout);
            self::assertStringContainsString('Restoring database from backup ... done', $stdout);
            self::assertNull($db->getTableSchema('restore_scratch', true));
        } finally {
            $db->createCommand('DROP TABLE IF EXISTS [[restore_scratch]]')->execute();
            unlink($filename);
        }
    }

    public function testTheTemplateRendersAMigration(): void
    {
        $controller = $this->createMigrationController();
        $content = $controller->renderFile(Yii::getAlias($controller->templateFile), [
            'className' => 'M260101000000Test',
            'namespace' => 'App\\Migrations',
        ]);

        self::assertStringContainsString('class M260101000000Test extends Migration', $content);
    }

    public function testActionConfig(): void
    {
        $controller = $this->createMigrationController();
        $controller->dbFile = "$this->configPath/db.php";
        $controller->runAction('config');

        self::assertStringContainsString('Generate database connection credentials?', $controller->flushStdOutBuffer());
    }

    /**
     * Without a terminal every prompt answers its default: the credentials would be written empty.
     */
    public function testActionConfigRefusesToRunUnattended(): void
    {
        $controller = $this->createMigrationController();
        $controller->dbFile = "$this->configPath/db.php";
        $controller->interactive = false;

        self::assertSame(ExitCode::USAGE, $controller->actionConfig());
        self::assertStringContainsString('only be entered interactively', $controller->flushStdOutBuffer());
        self::assertFileDoesNotExist((string)Yii::getAlias("$this->configPath/db.php"));
    }

    public function testActionConfigWithCredentials(): void
    {
        $controller = $this->createMigrationController();
        $controller->resetDbCredentials();

        $controller->dbFile = "$this->configPath/db.php";
        $controller->confirmCreateDbCredentialsPrompt = true;
        $controller->runAction('up');

        $stdout = $controller->flushStdOutBuffer();

        self::assertStringContainsString('Database connection credentials saved.', $stdout);
        self::assertStringContainsString('No new migrations found. Your system is up-to-date.', $stdout);

        self::assertFileExists(Yii::getAlias($controller->dbFile));
    }

    protected function createMigrationController(): MigrateControllerMock
    {
        return new MigrateControllerMock('migration', Application::current());
    }
}

class MigrateControllerMock extends MigrateController
{
    use StdOutBufferControllerTrait;

    public function applyMigration(string $class): bool
    {
        $this->db = Yii::$app->getDb();
        return $this->migrateUp($class);
    }

    public bool $confirmCreateDbCredentialsPrompt = false;
    public bool $confirmFresh = false;
    public ?int $backupExitCode = null;

    #[Override]
    public function actionBackup(): int
    {
        return $this->backupExitCode ?? parent::actionBackup();
    }

    private ?string $dbHost = null;
    private ?string $dbName = null;
    private ?string $dbPort = null;
    private ?string $dbUsername = null;
    private ?string $dbPassword = null;

    public function resetDbCredentials(): void
    {
        $dsn = (string)Application::current()->getDb()->dsn;

        $this->dbHost = preg_replace('/^.*host=([^;]+).*$/i', '$1', $dsn);
        $this->dbName = preg_replace('/^.*dbname=([^;]+).*$/i', '$1', $dsn);
        $this->dbPort = preg_replace('/^.*port=([^;]+).*$/i', '$1', $dsn);

        $this->dbUsername = Application::current()->getDb()->username;
        $this->dbPassword = Application::current()->getDb()->password;

        Application::current()->getDb()->dsn = '';
    }

    #[Override]
    public function confirm($message, $default = false): bool
    {
        switch ($message) {
            case 'Override existing database connection credentials?':
            case 'Generate database connection credentials?':
                if ($this->confirmCreateDbCredentialsPrompt) {
                    return true;
                }
                break;

            case 'Create owner user account?':
                return false;
        }

        if ($this->confirmFresh && str_starts_with($message, 'Are you sure you want to drop all tables')) {
            return true;
        }

        $this->stdout($message);
        return false;
    }

    /**
     * @param array<string, mixed> $options
     */
    #[Override]
    public function prompt($text, $options = []): string
    {
        return match ($text) {
            'Enter database host:' => $this->dbHost,
            'Enter port or leave empty:' => $this->dbPort,
            'Enter database name:' => $this->dbName,
            'Enter username:' => $this->dbUsername,
            'Select backup to restore (number):' => '1',
            default => parent::prompt($text, $options),
        };
    }

    #[Override]
    public function hiddenPasswordPrompt(): string
    {
        return $this->dbPassword;
    }
}

class RbacCacheTestMigration extends Migration
{
    #[Override]
    public function safeUp(): bool
    {
        return true;
    }
}
