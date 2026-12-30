<?php

declare(strict_types=1);

namespace Seventhings\Models;

use Seventhings\Models\Enums\TaskReferenceStatus;
use Seventhings\Models\Enums\TaskReferenceType;

readonly class TaskReferenceInput
{
    /**
     * @param TaskReferenceStatus|null $status omitted when null. Pass the stored
     *     status back on updates: the server reads an omitted one as open
     */
    public function __construct(
        public TaskReferenceType $type,
        public string $uuid,
        public ?TaskReferenceStatus $status = null,
    ) {}

    public function toArray(): array
    {
        $data = [
            'type' => $this->type->value,
            'uuid' => $this->uuid,
        ];

        if ($this->status !== null) {
            $data['status'] = $this->status->value;
        }

        return $data;
    }
}
