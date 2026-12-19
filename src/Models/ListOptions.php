<?php

declare(strict_types=1);

namespace Seventhings\Models;

use Seventhings\Models\Enums\SortDirection;

readonly class ListOptions
{
    /**
     * @param int|null $page
     * @param int|null $perPage
     * @param array<string, SortDirection> $sort
     * @param FilterEntry[] $filters
     */
    public function __construct(
        public ?int $page = null,
        public ?int $perPage = null,
        public array $sort = [],
        public array $filters = [],
    ) {}

    public function toQueryString(): string
    {
        return $this->encode(false);
    }

    /**
     * Like {@see toQueryString()} but sends sort directions in lowercase
     * ("asc"/"desc"), as required by endpoints whose sort enum is lowercase
     * (the task list).
     */
    public function toLowercaseSortQueryString(): string
    {
        return $this->encode(true);
    }

    private function encode(bool $lowercaseSort): string
    {
        $parts = [];

        if ($this->page !== null) {
            $parts[] = 'page=' . $this->page;
        }

        if ($this->perPage !== null) {
            $parts[] = 'per_page=' . $this->perPage;
        }

        $sort = $this->sort;
        ksort($sort, SORT_STRING); // deterministic query strings
        foreach ($sort as $field => $direction) {
            $value = $lowercaseSort ? strtolower($direction->value) : $direction->value;
            $parts[] = 'sort[' . $field . ']=' . $value;
        }

        return implode('&', [...$parts, ...FilterEntry::toQueryParts($this->filters)]);
    }
}
