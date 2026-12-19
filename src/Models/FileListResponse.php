<?php

declare(strict_types=1);

namespace Seventhings\Models;

/** A page of files. */
readonly class FileListResponse
{
    /** @param FileResponse[] $items */
    public function __construct(
        public array $items,
        public int $page,
        public int $perPage,
        public int $total,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            items: array_map(fn(array $i) => FileResponse::fromArray($i), $data['items'] ?? []),
            page: $data['page'] ?? 0,
            perPage: $data['per_page'] ?? 0,
            total: $data['total'] ?? 0,
        );
    }
}
