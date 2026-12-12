<?php

declare(strict_types=1);

namespace Hirtz\Skeleton\Tests\Console;

use Hirtz\Skeleton\Console\Controllers\SearchController;
use Hirtz\Skeleton\Models\Search;
use Hirtz\Skeleton\Models\User;
use Hirtz\Skeleton\Modules\Admin\Module;
use Hirtz\Skeleton\Search\MysqlDriver;
use Hirtz\Skeleton\Search\Search as SearchComponent;
use Hirtz\Skeleton\Search\SearchDriverInterface;
use Hirtz\Skeleton\Test\TestCase;
use Hirtz\Skeleton\Test\Traits\StdOutBufferControllerTrait;
use Hirtz\Skeleton\Test\Traits\UserFixtureTrait;
use Override;
use Yii;
use yii\console\ExitCode;

class SearchControllerTest extends TestCase
{
    use UserFixtureTrait;

    public function testActionRebuildIndexesEveryRegisteredClass(): void
    {
        Search::deleteAll();

        $controller = $this->createSearchController();
        self::assertSame(ExitCode::OK, $controller->actionRebuild());

        self::assertStringContainsString('Indexing ' . User::class, $controller->flushStdOutBuffer());

        self::assertSame(
            (int)User::find()->count(),
            (int)Search::find()->where(['model_class' => User::class])->count()
        );

        $user = $this->getUserFromFixture('admin');
        $document = Search::findOne(['model_class' => User::class, 'model_id' => $user->id]);

        self::assertSame($user->name, $document->title);
        self::assertStringContainsString($user->email, (string)$document->content);
    }

    public function testActionRebuildFiltersByShortName(): void
    {
        Search::deleteAll();

        $controller = $this->createSearchController();
        $controller->actionRebuild('User');

        self::assertStringContainsString('Indexing ' . User::class, $controller->flushStdOutBuffer());
        self::assertNotEmpty(Search::find()->where(['model_class' => User::class])->all());
    }

    public function testAnUnknownNameIndexesNothing(): void
    {
        Search::deleteAll();

        $controller = $this->createSearchController();
        $controller->actionRebuild('Nope');

        self::assertSame('', $controller->flushStdOutBuffer());
        self::assertEmpty(Search::find()->all());
    }

    public function testActionRebuildKeepsTheRows(): void
    {
        $this->createSearchController()->actionRebuild();
        $ids = $this->getRowIds();

        $this->createSearchController()->actionRebuild();

        self::assertNotEmpty($ids);
        self::assertSame($ids, $this->getRowIds());
    }

    public function testActionRebuildDeletesTheRowOfARecordNoLongerFound(): void
    {
        $this->createSearchController()->actionRebuild();

        $this->insertRow(999999, '2000-01-01 00:00:00');
        $this->insertRow(999998, '2099-01-01 00:00:00');

        $this->createSearchController()->actionRebuild();

        self::assertNull(Search::findOne(['model_class' => User::class, 'model_id' => 999999]));
        self::assertNotNull(Search::findOne(['model_class' => User::class, 'model_id' => 999998]));
    }

    public function testActionRebuildDeletesTheRowsOfRecordsNotSearchable(): void
    {
        $this->createSearchController()->actionRebuild();
        Search::updateAll(['updated_at' => '2000-01-01 00:00:00']);

        Yii::$container->set(User::class, SearchControllerUnsearchableUser::class);
        $this->createSearchController()->actionRebuild('User');

        self::assertEmpty(Search::find()->where(['model_class' => User::class])->all());
    }

    public function testActionOptimize(): void
    {
        $this->setDriver(SearchControllerDriver::class);

        $controller = $this->createSearchController();
        self::assertSame(ExitCode::OK, $controller->actionOptimize());
        self::assertStringContainsString('Optimizing search index ...', $controller->flushStdOutBuffer());

        $this->setDriver(SearchControllerFailingDriver::class);

        $controller = $this->createSearchController();
        self::assertSame(ExitCode::UNSPECIFIED_ERROR, $controller->actionOptimize());
        self::assertStringContainsString('Optimizing the search index failed.', $controller->flushStdOutBuffer());
    }

    public function testActionClearRemovesEverything(): void
    {
        $this->createSearchController()->actionRebuild();
        self::assertNotEmpty(Search::find()->all());

        $controller = $this->createSearchController();
        self::assertSame(ExitCode::OK, $controller->actionClear());

        self::assertStringContainsString('Clearing search index ...', $controller->flushStdOutBuffer());
        self::assertEmpty(Search::find()->all());
    }

    public function testActionClearRemovesOneClass(): void
    {
        $this->createSearchController()->actionRebuild();
        self::assertNotEmpty(Search::find()->where(['model_class' => User::class])->all());

        $controller = $this->createSearchController();
        $controller->actionClear(User::class);

        self::assertEmpty(Search::find()->where(['model_class' => User::class])->all());
    }

    public function testAContainerSubclassIsIndexedUnderTheRegisteredClass(): void
    {
        Yii::$container->set(User::class, SearchControllerUser::class);
        Search::deleteAll();

        $controller = $this->createSearchController();
        $controller->actionRebuild('SearchControllerUser');

        self::assertStringContainsString('Indexing ' . User::class, $controller->flushStdOutBuffer());
        self::assertEmpty(Search::find()->where(['model_class' => SearchControllerUser::class])->all());

        $user = $this->getUserFromFixture('admin');
        self::assertNotNull(Search::findOne(['model_class' => User::class, 'model_id' => $user->id]));

        $controller->actionClear('User');
        self::assertEmpty(Search::find()->where(['model_class' => User::class])->all());
    }

    public function testTheCommandsRefuseToRunWhileTheSearchIsDisabled(): void
    {
        /** @var Module $module */
        $module = Yii::$app->getModule('admin');
        $module->enableSearch = false;

        $controller = $this->createSearchController();

        self::assertSame(ExitCode::CONFIG, $controller->actionRebuild());
        self::assertSame(ExitCode::CONFIG, $controller->actionClear());
        self::assertSame(ExitCode::CONFIG, $controller->actionOptimize());

        self::assertStringContainsString('The search index is disabled', $controller->flushStdOutBuffer());
    }

    /**
     * @return list<int>
     */
    private function getRowIds(): array
    {
        return array_values(array_map(intval(...), Search::find()->select('id')->orderBy(['id' => SORT_ASC])->column()));
    }

    private function insertRow(int $modelId, string $updatedAt): void
    {
        Yii::$app->getDb()->createCommand()->insert(Search::tableName(), [
            'model_class' => User::class,
            'model_id' => $modelId,
            'language' => 'en-US',
            'title' => 'Stale',
            'updated_at' => $updatedAt,
        ])->execute();
    }

    /**
     * Optimizing for real runs DDL, which would commit the test's transaction (see `MysqlDriverTest`).
     *
     * @param class-string<SearchDriverInterface> $driver
     */
    private function setDriver(string $driver): void
    {
        Yii::$app->set('search', ['class' => SearchComponent::class, 'driver' => $driver]);
    }

    private function createSearchController(): SearchControllerMock
    {
        return new SearchControllerMock('search', Yii::$app);
    }
}

class SearchControllerMock extends SearchController
{
    use StdOutBufferControllerTrait;
}

class SearchControllerUser extends User
{
}

class SearchControllerUnsearchableUser extends User
{
    #[Override]
    public function isSearchable(): bool
    {
        return false;
    }
}

class SearchControllerDriver extends MysqlDriver
{
    #[Override]
    public function optimize(): bool
    {
        return true;
    }
}

class SearchControllerFailingDriver extends MysqlDriver
{
    #[Override]
    public function optimize(): bool
    {
        return false;
    }
}
