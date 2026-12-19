<?php

declare(strict_types=1);

namespace Seventhings\Models;

/** A page of object comments. */
readonly class ObjectCommentListResponse
{
    /** @param ObjectComment[] $items */
    public function __construct(
        public array $items,
        public int $page,
        public int $perPage,
        public int $total,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            items: array_map(fn(array $i) => ObjectComment::fromArray($i), $data['items'] ?? []),
            page: $data['page'] ?? 0,
            perPage: $data['per_page'] ?? 0,
            total: $data['total'] ?? 0,
        );
    }
}
