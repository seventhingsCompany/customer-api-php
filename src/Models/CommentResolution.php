<?php

declare(strict_types=1);

namespace Seventhings\Models;

/** Who resolved a comment and when. */
readonly class CommentResolution
{
    /** @param string $at resolution time (RFC 3339, UTC) */
    public function __construct(
        public string $at,
        public CommentUser $by,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            at: $data['at'],
            by: CommentUser::fromArray($data['by']),
        );
    }
}
