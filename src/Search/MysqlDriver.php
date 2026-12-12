<?php

declare(strict_types=1);

namespace Hirtz\Skeleton\Search;

use DateTimeInterface;
use Hirtz\Skeleton\Db\DateTime;
use Hirtz\Skeleton\Models\Search;
use Override;
use Yii;
use yii\db\Exception;

class MysqlDriver implements SearchDriverInterface
{
    #[Override]
    public function index(SearchDocument ...$documents): void
    {
        if (!$documents) {
            return;
        }

        $updatedAt = (string)new DateTime();
        $rowIds = $this->findRowIds(...$documents);
        $rows = [];

        foreach ($documents as $document) {
            $rows[] = [
                'id' => $rowIds[$document->modelClass][$document->modelId][$document->language] ?? null,
                'model_class' => $document->modelClass,
                'model_id' => $document->modelId,
                'language' => $document->language,
                'tenant_id' => $document->tenantId,
                'status' => $document->status,
                'weight' => $document->weight,
                'title' => $document->title,
                'content' => $document->content,
                'updated_at' => $updatedAt,
            ];

            unset($rowIds[$document->modelClass][$document->modelId][$document->language]);
        }

        $this->upsert($rows);

        $droppedIds = [];

        foreach ($rowIds as $models) {
            foreach ($models as $languages) {
                $droppedIds = [...$droppedIds, ...array_values($languages)];
            }
        }

        if ($droppedIds) {
            Search::deleteAll(['id' => $droppedIds]);
        }
    }

    /**
     * @return array<string, array<int, array<string, int>>>
     */
    protected function findRowIds(SearchDocument ...$documents): array
    {
        $modelIds = [];

        foreach ($documents as $document) {
            $modelIds[$document->modelClass][$document->modelId] = $document->modelId;
        }

        $rowIds = [];

        foreach ($modelIds as $modelClass => $ids) {
            $rows = Search::find()
                ->select(['id', 'model_id', 'language'])
                ->where(['model_class' => $modelClass, 'model_id' => array_values($ids)])
                ->asArray()
                ->all();

            foreach ($rows as $row) {
                $rowIds[$modelClass][(int)$row['model_id']][(string)$row['language']] = (int)$row['id'];
            }
        }

        return $rowIds;
    }

    /**
     * Keyed on `id`: a collision on the `model` key undoes an insert, which lowers InnoDB's row estimate, the fulltext
     * total, until the score overflows.
     *
     * @param non-empty-list<array<string, mixed>> $rows
     */
    protected function upsert(array $rows): void
    {
        $db = Search::getDb();
        $columns = array_keys($rows[0]);
        $params = [];

        $sql = $db->getQueryBuilder()->batchInsert(Search::tableName(), $columns, $rows, $params);
        $updates = [];

        foreach (array_diff($columns, ['id', 'model_class', 'model_id', 'language']) as $column) {
            $column = $db->quoteColumnName($column);
            $updates[] = "$column = VALUES($column)";
        }

        $db->createCommand($sql . ' ON DUPLICATE KEY UPDATE ' . implode(', ', $updates), $params)->execute();
    }

    #[Override]
    public function optimize(): bool
    {
        $db = Search::getDb();

        try {
            $db->createCommand('ALTER TABLE ' . $db->quoteTableName(Search::tableName()) . ' FORCE')->execute();
            return true;
        } catch (Exception $exception) {
            Yii::error($exception->getMessage(), __METHOD__);
            return false;
        }
    }

    #[Override]
    public function delete(string $modelClass, int $modelId): void
    {
        Search::deleteAll([
            'model_class' => $modelClass,
            'model_id' => $modelId,
        ]);
    }

    #[Override]
    public function search(SearchRequest $request): SearchResultSet
    {
        $rows = $this->createQuery($request)
            ->orderByScore()
            ->limit($request->limit)
            ->offset($request->offset)
            ->asArray()
            ->all();

        $hits = [];

        foreach ($rows as $row) {
            /** @var class-string $modelClass */
            $modelClass = $row['model_class'];
            $hits[] = new SearchHit($modelClass, (int)$row['model_id'], (float)$row['score']);
        }

        return new SearchResultSet($hits);
    }

    #[Override]
    public function count(SearchRequest $request): int
    {
        return (int)$this->createQuery($request)->count();
    }

    #[Override]
    public function clear(?string $modelClass = null, ?DateTimeInterface $indexedBefore = null): void
    {
        $condition = ['and'];

        if ($modelClass !== null) {
            $condition[] = ['model_class' => $modelClass];
        }

        if ($indexedBefore !== null) {
            $condition[] = ['<', 'updated_at', gmdate('Y-m-d H:i:s', $indexedBefore->getTimestamp())];
        }

        Search::deleteAll(count($condition) > 1 ? $condition : null);
    }

    /**
     * @return SearchQuery<Search>
     */
    protected function createQuery(SearchRequest $request): SearchQuery
    {
        $query = Search::find()
            ->matching($request->query)
            ->groupByModel();

        if ($request->languages) {
            $query->languages($request->languages);
        }

        if ($request->models) {
            $query->models($request->models);
        }

        if ($request->tenantId !== null) {
            $query->tenant($request->tenantId);
        }

        if ($request->status !== null) {
            $query->whereStatus($request->status);
        }

        return $query;
    }
}
