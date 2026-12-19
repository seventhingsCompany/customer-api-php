<?php

declare(strict_types=1);

namespace Seventhings\Models;

/** Request body for writing an object comment. The text must not be empty. */
readonly class ObjectCommentInput
{
    public function __construct(
        public string $text,
    ) {}

    public function toArray(): array
    {
        return ['text' => $this->text];
    }
}
