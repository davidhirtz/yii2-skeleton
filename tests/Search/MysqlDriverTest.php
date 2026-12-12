<?php

declare(strict_types=1);

namespace Hirtz\Skeleton\Tests\Search;

use Hirtz\Skeleton\Db\Dsn;
use Hirtz\Skeleton\Models\Interfaces\StatusAttributeInterface;
use Hirtz\Skeleton\Models\Search;
use Hirtz\Skeleton\Models\User;
use Hirtz\Skeleton\Search\MysqlDriver;
use Hirtz\Skeleton\Search\SearchDocument;
use Hirtz\Skeleton\Search\SearchRequest;
use Hirtz\Skeleton\Search\SearchText;
use Hirtz\Skeleton\Test\TestCase;
use Override;
use Yii;
use yii\db\Exception;

/**
 * Commits its rows: InnoDB fulltext sees only committed rows, and a deleted row reaches `INNODB_FT_DELETED` at commit.
 */
class MysqlDriverTest extends TestCase
{
    private const int COMMERCE_ID = 201;
    private const int EMAIL_ID = 202;
    private const int OTHER_ID = 203;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        Yii::$app->getDb()->getTransaction()?->commit();
        Search::deleteAll();
        Yii::$app->getDb()->createCommand('ALTER TABLE ' . Search::tableName() . ' FORCE')->execute();
    }

    #[Override]
    protected function tearDown(): void
    {
        Search::deleteAll();
        parent::tearDown();
    }

    /**
     * Needs no privilege: a deleted row per upsert would move the scores, as #835 measured.
     */
    public function testUpsertingUnchangedTextKeepsTheScores(): void
    {
        $this->indexDefaultDocuments();
        $scores = $this->getScores('com');

        for ($i = 0; $i < 20; $i++) {
            $this->indexDefaultDocuments();
        }

        self::assertCount(2, $scores);

        foreach ($scores as $score) {
            self::assertGreaterThan(0.0, $score);
        }

        self::assertEqualsWithDelta($scores, $this->getScores('com'), 1e-9);
    }

    /**
     * The fulltext total is InnoDB's row estimate, which a collision on the `model` key would lower each time.
     */
    public function testUpsertingKeepsTheRowEstimate(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->indexDefaultDocuments();
        }

        $db = Yii::$app->getDb();

        $estimate = $db->createCommand('SELECT TABLE_ROWS FROM information_schema.TABLES WHERE TABLE_SCHEMA = :schema AND TABLE_NAME = :table', [
            ':schema' => Dsn::fromString($db->dsn)->database,
            ':table' => $db->getSchema()->getRawTableName(Search::tableName()),
        ])->queryScalar();

        self::assertSame(6, (int)$estimate);
    }

    public function testUpsertingUnchangedTextAddsNoDeletedRow(): void
    {
        $this->indexDefaultDocuments();
        $ids = $this->getRowIds();
        $deleted = $this->countDeletedRows();

        $this->indexDefaultDocuments();

        self::assertSame($ids, $this->getRowIds());
        self::assertSame($deleted, $this->countDeletedRows());
    }

    public function testAChangedStateUpdatesTheRowInPlace(): void
    {
        $this->indexDefaultDocuments();
        $ids = $this->getRowIds();
        $deleted = $this->countDeletedRows();

        $this->getDriver()->index($this->createDocument(
            self::COMMERCE_ID,
            'Commerce',
            'Commerce department',
            tenantId: 2,
            status: StatusAttributeInterface::STATUS_DISABLED,
            weight: 2.5,
        ));

        $row = Search::findOne(['model_class' => User::class, 'model_id' => self::COMMERCE_ID]);

        self::assertNotNull($row);
        self::assertSame(2, $row->tenant_id);
        self::assertSame(StatusAttributeInterface::STATUS_DISABLED, $row->status);
        self::assertEqualsWithDelta(2.5, (float)$row->weight, 0.001);
        self::assertSame($ids, $this->getRowIds());
        self::assertSame($deleted, $this->countDeletedRows());
    }

    public function testAChangedTextRewritesThatLanguageAlone(): void
    {
        $this->getDriver()->index(
            $this->createDocument(self::OTHER_ID, 'Kontakt', 'Formular'),
            $this->createDocument(self::OTHER_ID, 'Kontakt', 'Formular', language: 'de'),
        );

        $ids = $this->getRowIds();
        $deleted = $this->countDeletedRows();

        $this->getDriver()->index(
            $this->createDocument(self::OTHER_ID, 'Contact', 'Form'),
            $this->createDocument(self::OTHER_ID, 'Kontakt', 'Formular', language: 'de'),
        );

        $row = Search::findOne(['model_class' => User::class, 'model_id' => self::OTHER_ID, 'language' => 'en-US']);

        self::assertSame('Contact', $row?->title);
        self::assertSame($ids, $this->getRowIds());
        self::assertSame($deleted + 1, $this->countDeletedRows());
    }

    public function testADroppedLanguageIsDeletedAndANewOneInserted(): void
    {
        $this->getDriver()->index(
            $this->createDocument(self::OTHER_ID, 'Kontakt', 'Formular'),
            $this->createDocument(self::OTHER_ID, 'Kontakt', 'Formular', language: 'de'),
        );

        $this->getDriver()->index(
            $this->createDocument(self::OTHER_ID, 'Kontakt', 'Formular'),
            $this->createDocument(self::OTHER_ID, 'Kontakt', 'Formular', language: 'fr'),
        );

        self::assertSame(['en-US', 'fr'], $this->getLanguages(self::OTHER_ID));
    }

    public function testIndexingANewRecordTwiceLeavesOneRowPerLanguage(): void
    {
        $documents = [
            $this->createDocument(self::OTHER_ID, 'Kontakt', 'Formular'),
            $this->createDocument(self::OTHER_ID, 'Kontakt', 'Formular', language: 'de'),
        ];

        $this->getDriver()->index(...$documents);
        $this->getDriver()->index(...$documents);

        self::assertSame(['de', 'en-US'], $this->getLanguages(self::OTHER_ID));
    }

    public function testAnotherRecordOfTheClassIsLeftAlone(): void
    {
        $this->indexDefaultDocuments();
        $this->getDriver()->index($this->createDocument(self::OTHER_ID, 'Kontakt', 'Formular'));

        self::assertSame(['en-US'], $this->getLanguages(self::COMMERCE_ID));
        self::assertSame(['en-US'], $this->getLanguages(self::EMAIL_ID));
    }

    public function testOptimizeEmptiesTheDeletedRows(): void
    {
        $this->indexDefaultDocuments();
        $this->getDriver()->delete(User::class, self::EMAIL_ID);

        self::assertGreaterThan(0, $this->countDeletedRows());
        self::assertTrue($this->getDriver()->optimize());
        self::assertSame(0, $this->countDeletedRows());
    }

    /**
     * Serialized across paratest workers, which share the server-wide `innodb_ft_aux_table`.
     */
    private function countDeletedRows(): int
    {
        $db = Yii::$app->getDb();
        $table = Dsn::fromString($db->dsn)->database . '/' . $db->getSchema()->getRawTableName(Search::tableName());

        if (!$db->createCommand("SELECT GET_LOCK('search_ft_aux', 10)")->queryScalar()) {
            self::fail('The `search_ft_aux` lock was not released.');
        }

        try {
            $db->createCommand('SET GLOBAL innodb_ft_aux_table = ' . $db->quoteValue($table))->execute();
            return (int)$db->createCommand('SELECT COUNT(*) FROM information_schema.INNODB_FT_DELETED')->queryScalar();
        } catch (Exception $exception) {
            self::markTestSkipped('Reading `INNODB_FT_DELETED` needs `SUPER` and `PROCESS`: ' . $exception->getMessage());
        } finally {
            $db->createCommand("SELECT RELEASE_LOCK('search_ft_aux')")->execute();
        }
    }

    /**
     * @return array<int, float>
     */
    private function getScores(string $query): array
    {
        $scores = [];

        foreach ($this->getDriver()->search(new SearchRequest($query))->hits as $hit) {
            $scores[$hit->modelId] = $hit->score;
        }

        return $scores;
    }

    /**
     * @return list<int>
     */
    private function getRowIds(): array
    {
        return array_values(array_map(intval(...), Search::find()->select('id')->orderBy(['id' => SORT_ASC])->column()));
    }

    /**
     * @return list<string>
     */
    private function getLanguages(int $modelId): array
    {
        return array_values(Search::find()
            ->select('language')
            ->where(['model_class' => User::class, 'model_id' => $modelId])
            ->orderBy(['language' => SORT_ASC])
            ->column());
    }

    private function indexDefaultDocuments(): void
    {
        $this->getDriver()->index(
            $this->createDocument(self::COMMERCE_ID, 'Commerce', 'Commerce department'),
            $this->createDocument(self::EMAIL_ID, 'Hausmeister', 'hausmeister@domain.com'),
            // Documents without `com`, or its IDF would be zero from the start
            $this->createDocument(211, 'Impressum', 'Rechtliche Angaben'),
            $this->createDocument(212, 'Datenschutz', 'Siehe auch Impressum'),
            $this->createDocument(213, 'Bergbahn AG', 'Die Bergbahn AG'),
            $this->createDocument(214, 'Sonderangebot', 'Nur heute'),
        );
    }

    private function createDocument(
        int $modelId,
        string $title,
        string $content,
        string $language = 'en-US',
        ?int $tenantId = 1,
        int $status = StatusAttributeInterface::STATUS_ENABLED,
        float $weight = 1.0,
    ): SearchDocument {
        $content = trim("$title $content " . SearchText::getIndexTokens("$title $content"));

        return new SearchDocument(
            modelClass: User::class,
            modelId: $modelId,
            language: $language,
            title: $title,
            content: $content,
            tenantId: $tenantId,
            status: $status,
            weight: $weight,
        );
    }

    private function getDriver(): MysqlDriver
    {
        return new MysqlDriver();
    }
}
