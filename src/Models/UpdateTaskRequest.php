<?php

declare(strict_types=1);

namespace Seventhings\Models;

readonly class UpdateTaskRequest
{
    /**
     * @param string[] $assignees
     * @param TaskReferenceInput[] $references
     * @param TimeInterval[]|null $reminders null omits reminders; an empty
     *     array explicitly disables them; a zero interval means "on the deadline"
     * @param string[]|null $attachments
     * @param string[]|null $tags free-form labels (1..64 characters each);
     *     null omits the field (an update keeps the task's tags), an empty
     *     array removes them all
     */
    public function __construct(
        public string $title,
        public ?string $deadline,
        public array $assignees,
        public array $references,
        public ?array $reminders,
        public ?TimeInterval $recurringSchedule,
        public ?string $comment = null,
        public ?array $attachments = null,
        public ?bool $notify = null,
        public ?array $tags = null,
    ) {}

    public function toArray(): array
    {
        $data = [
            'title' => $this->title,
            'deadline' => $this->deadline,
            'assignees' => $this->assignees,
            'references' => array_map(fn(TaskReferenceInput $r) => $r->toArray(), $this->references),
            'recurring_schedule' => $this->recurringSchedule?->toArray(),
        ];

        if ($this->reminders !== null) {
            $data['reminders'] = array_map(fn(TimeInterval $r) => $r->toArray(), $this->reminders);
        }

        if ($this->comment !== null) {
            $data['comment'] = $this->comment;
        }

        if ($this->attachments !== null) {
            $data['attachments'] = $this->attachments;
        }

        if ($this->notify !== null) {
            $data['notify'] = $this->notify;
        }

        if ($this->tags !== null) {
            $data['tags'] = $this->tags;
        }

        return $data;
    }
}
