<?php

declare(strict_types=1);

namespace Hirtz\Skeleton\Search;

use DateTimeInterface;

/**
 * Deliberately thin, so a real search engine can replace {@see MysqlDriver} without touching models or hydration.
 */
interface SearchDriverInterface
{
    public function index(SearchDocument ...$documents): void;

    /**
     * @param class-string $modelClass
     */
    public function delete(string $modelClass, int $modelId): void;

    public function search(SearchRequest $request): SearchResultSet;

    public function count(SearchRequest $request): int;

    /**
     * `$indexedBefore` keeps every document indexed since, which a rebuild in place uses to drop what it did not index.
     *
     * @param class-string|null $modelClass
     */
    public function clear(?string $modelClass = null, ?DateTimeInterface $indexedBefore = null): void;

    /**
     * Purges what deletes and text changes left in the index; may block writes while it runs.
     */
    public function optimize(): bool;
}
