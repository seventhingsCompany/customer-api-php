<?php

declare(strict_types=1);

namespace Seventhings\Models;

/** A page of categories. $total counts all categories, not only this page. */
readonly class CategoryListResponse
{
    /** @param Category[] $items */
    public function __construct(
        public array $items,
        public int $page,
        public int $perPage,
        public int $total,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            items: array_map(fn(array $i) => Category::fromArray($i), $data['items'] ?? []),
            page: $data['page'] ?? 0,
            perPage: $data['per_page'] ?? 0,
            total: $data['total'] ?? 0,
        );
    }
}
