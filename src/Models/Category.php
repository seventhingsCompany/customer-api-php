<?php

declare(strict_types=1);

namespace Seventhings\Models;

/** An object category (see CategoriesService::list()). */
readonly class Category
{
    public function __construct(
        public string $uuid,
        public int $id,
        public string $name,
        public int $position,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            uuid: $data['uuid'],
            id: $data['id'],
            name: $data['name'],
            position: $data['position'] ?? 0,
        );
    }
}
