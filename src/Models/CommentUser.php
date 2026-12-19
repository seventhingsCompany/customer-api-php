<?php

declare(strict_types=1);

namespace Seventhings\Models;

/** Author or resolver of an object comment. */
readonly class CommentUser
{
    /** @param string|null $name null when the user no longer exists */
    public function __construct(
        public string $uuid,
        public ?string $name,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            uuid: $data['uuid'],
            name: $data['name'] ?? null,
        );
    }
}
