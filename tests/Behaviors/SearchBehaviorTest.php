<?php

declare(strict_types=1);

namespace Hirtz\Skeleton\Tests\Behaviors;

use Hirtz\Skeleton\Behaviors\SearchBehavior;
use Hirtz\Skeleton\Db\ActiveRecord;
use Hirtz\Skeleton\Models\Interfaces\SearchableInterface;
use Hirtz\Skeleton\Models\Search;
use Hirtz\Skeleton\Models\Traits\AdminModelTrait;
use Hirtz\Skeleton\Models\Traits\SearchableTrait;
use Hirtz\Skeleton\Modules\Admin\Module;
use Hirtz\Skeleton\Search\Search as SearchComponent;
use Hirtz\Skeleton\Test\TestCase;
use Override;
use Yii;

/**
 * The index rows are read with an ordinary `WHERE`, so these tests stay inside the rolled back transaction; only a
 * `MATCH` would need committed rows.
 */
class SearchBehaviorTest extends TestCase
{
    private const string AGED_AT = '2000-01-01 00:00:00';

    #[Override]
    protected function setUpSchema(): void
    {
        Yii::$app->getDb()->createCommand()
            ->createTable(SearchableActiveRecord::tableName(), [
                'id' => 'pk',
                'name' => 'string null',
                'content' => 'text null',
                'excluded' => 'string null',
                'tenant_id' => 'int unsigned null',
            ])
            ->execute();
    }

    #[Override]
    protected function tearDownSchema(): void
    {
        Yii::$app->getDb()->createCommand()
            ->dropTable(SearchableActiveRecord::tableName())
            ->execute();
    }

    public function testInsertWritesOneDocumentPerLanguage(): void
    {
        Yii::$app->getI18n()->setLanguages(['en-US', 'de']);

        $record = $this->createRecord();
        self::assertTrue($record->insert(), print_r($record->getErrors(), true));

        $documents = $this->findDocuments($record);

        self::assertCount(2, $documents);
        self::assertSame(['de', 'en-US'], array_map(fn (Search $s): string => $s->language, $documents));

        $document = $documents[1];

        self::assertSame('Müller', $document->title);
        self::assertSame(7, (int)$document->tenant_id);
        self::assertSame(0.5, (float)$document->weight);
        self::assertStringContainsString('Mueller', $document->content);
    }

    public function testUpdateRewritesOnlyWhenASearchAttributeChanged(): void
    {
        $record = $this->createRecord();
        $record->insert();

        $this->ageDocuments($record);

        $record->tenant_id = 8;
        self::assertSame(1, $record->update());

        $document = $this->findDocuments($record)[0];

        self::assertNotSame(self::AGED_AT, (string)$document->updated_at);
        self::assertSame(8, (int)$document->tenant_id);

        $this->ageDocuments($record);

        $record->excluded = 'not indexed';
        self::assertSame(1, $record->update());

        self::assertSame(self::AGED_AT, (string)$this->findDocuments($record)[0]->updated_at);
    }

    /**
     * A searchable attribute that is a getter carries no name of its own into `changedAttributes`, so the model
     * names the columns behind it — the media `File` indexes `filename` and has to name `basename`.
     */
    public function testAModelMayNameAnotherAttributeToReindexOn(): void
    {
        $record = $this->createRecord();
        $record->detachBehavior('SearchBehavior');
        $record->attachBehavior('SearchBehavior', [
            'class' => SearchBehavior::class,
            'attributes' => [...SearchBehavior::STATE_ATTRIBUTES, 'excluded'],
        ]);

        $record->insert();
        $this->ageDocuments($record);

        $record->excluded = 'not indexed, but still a trigger';
        self::assertSame(1, $record->update());

        self::assertNotSame(self::AGED_AT, (string)$this->findDocuments($record)[0]->updated_at);
    }

    public function testDeleteRemovesTheDocuments(): void
    {
        $record = $this->createRecord();
        $record->insert();

        self::assertNotEmpty($this->findDocuments($record));

        $record->delete();
        self::assertEmpty($this->findDocuments($record));
    }

    public function testRecordThatIsNotSearchableIsRemoved(): void
    {
        $record = $this->createRecord();
        $record->insert();

        self::assertNotEmpty($this->findDocuments($record));

        $record->isSearchable = false;
        $record->name = 'Schröder';

        self::assertSame(1, $record->update());
        self::assertEmpty($this->findDocuments($record));
    }

    public function testDisabledModuleWritesNothing(): void
    {
        $this->getAdminModule()->enableSearch = false;

        $record = $this->createRecord();
        $record->insert();

        self::assertEmpty($this->findDocuments($record));
    }

    public function testASubclassIsStoredUnderTheRegisteredClass(): void
    {
        SearchComponent::getComponent()->models = [SearchableActiveRecord::class];

        $record = SearchableSubclassActiveRecord::create();
        $record->name = 'Subclass';
        self::assertTrue($record->insert(), print_r($record->getErrors(), true));

        $inserted = $this->findDocumentClasses($record);

        $record->name = 'Renamed';
        $record->update();
        $updated = $this->findDocumentClasses($record);

        $record->delete();
        $deleted = $this->findDocumentClasses($record);

        self::assertSame([[SearchableActiveRecord::class], [SearchableActiveRecord::class], []], [$inserted, $updated, $deleted]);
    }

    private function createRecord(): SearchableActiveRecord
    {
        $record = SearchableActiveRecord::create();
        $record->name = 'Müller';
        $record->content = '<p>Straße &amp; Weg</p>';
        $record->tenant_id = 7;

        return $record;
    }

    /**
     * The row keeps its id when rewritten, so a new `updated_at` is what tells a rewrite.
     */
    private function ageDocuments(SearchableActiveRecord $record): void
    {
        Search::updateAll(['updated_at' => self::AGED_AT], ['model_class' => $record::class, 'model_id' => $record->id]);
    }

    /**
     * @return list<Search>
     */
    private function findDocuments(SearchableActiveRecord $record): array
    {
        return array_values(Search::find()
            ->where([
                'model_class' => $record::class,
                'model_id' => $record->id,
            ])
            ->orderBy(['language' => SORT_ASC])
            ->all());
    }

    /**
     * @return list<string>
     */
    private function findDocumentClasses(SearchableActiveRecord $record): array
    {
        /** @var list<string> $classes */
        $classes = Search::find()
            ->select('model_class')
            ->distinct()
            ->where(['model_id' => $record->id])
            ->column();

        return $classes;
    }

    private function getAdminModule(): Module
    {
        /** @var Module $module */
        $module = Yii::$app->getModule('admin');
        return $module;
    }
}

/**
 * @property int $id
 * @property string|null $name
 * @property string|null $content
 * @property string|null $excluded
 * @property int|null $tenant_id
 */
class SearchableActiveRecord extends ActiveRecord implements SearchableInterface
{
    use AdminModelTrait;
    use SearchableTrait;

    public bool $isSearchable = true;

    #[Override]
    public function getAdminRoute(): array|false
    {
        return false;
    }

    #[Override]
    public function getPermissionName(): string
    {
        return 'test';
    }

    #[Override]
    public function getSearchAttributes(): array
    {
        return ['name', 'content'];
    }

    #[Override]
    public function rules(): array
    {
        return [
            ...parent::rules(),
            [
                ['name', 'content', 'excluded'],
                'safe',
            ],
        ];
    }

    #[Override]
    public function getSearchWeight(): float
    {
        return 0.5;
    }

    #[Override]
    public function isSearchable(): bool
    {
        return $this->isSearchable;
    }

    #[Override]
    public static function tableName(): string
    {
        return '{{%test_searchable}}';
    }
}

class SearchableSubclassActiveRecord extends SearchableActiveRecord
{
}
