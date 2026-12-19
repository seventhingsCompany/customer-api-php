<?php

declare(strict_types=1);

namespace Seventhings\Models;

/** A comment on an object. */
readonly class ObjectComment
{
    /**
     * @param string $writtenAt time the comment was written (RFC 3339, UTC)
     * @param CommentResolution|null $resolution null while the comment is open
     */
    public function __construct(
        public string $uuid,
        public string $text,
        public string $writtenAt,
        public CommentUser $author,
        public ?CommentResolution $resolution,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            uuid: $data['uuid'],
            text: $data['text'],
            writtenAt: $data['written_at'],
            author: CommentUser::fromArray($data['author']),
            resolution: isset($data['resolution']) ? CommentResolution::fromArray($data['resolution']) : null,
        );
    }
}
