<?php

declare(strict_types=1);

namespace Seventhings\Models;

use Seventhings\Models\Enums\RentalCaseStatus;

/**
 * Complete replacement body for updating a rental case (PUT). Send the full
 * state, not a partial patch: omitted values may be cleared. Leave the kind
 * and times null to retain the stored kind and move times to the dates.
 */
readonly class UpdateRentalCaseRequest
{
    /**
     * @param RentalCaseReferenceInput[] $references
     * @param string[] $attachments
     * @param string[]|null $tags free-form labels (1..64 characters each);
     *     omitted when null (the stored tags are kept), an empty array
     *     removes them all
     * @param bool|null $notify whether notifications are sent; omitted when null
     * @param RentalCaseStatus|null $status moves the case to another status;
     *     omitted when null (the stored status is kept). The server allows only
     *     certain transitions, e.g. borrowed after confirmed, and answers
     *     others with 400
     */
    public function __construct(
        public string $title,
        public string $issueDate,
        public string $dueDate,
        public string $comment,
        public string $responsibleUserUuid,
        public RentalCaseRenter $renter,
        public array $references,
        public array $attachments,
        public ?TimeInterval $issueDateReminder = null,
        public ?TimeInterval $dueDateReminder = null,
        public ?bool $isFullDay = null,
        public ?string $issueAt = null,
        public ?string $dueAt = null,
        public ?array $tags = null,
        public ?bool $notify = null,
        public ?RentalCaseStatus $status = null,
    ) {}

    public function toArray(): array
    {
        $data = [
            'title' => $this->title,
            'issue_date' => $this->issueDate,
            'due_date' => $this->dueDate,
            'comment' => $this->comment,
            'responsible_user_uuid' => $this->responsibleUserUuid,
            'renter' => $this->renter->toArray(),
            'references' => array_map(fn(RentalCaseReferenceInput $r) => $r->toArray(), $this->references),
            'attachments' => $this->attachments,
        ];

        if ($this->issueDateReminder !== null) {
            $data['issue_date_reminder'] = $this->issueDateReminder->toArray();
        }

        if ($this->dueDateReminder !== null) {
            $data['due_date_reminder'] = $this->dueDateReminder->toArray();
        }

        if ($this->isFullDay !== null) {
            $data['is_full_day'] = $this->isFullDay;
        }

        if ($this->issueAt !== null) {
            $data['issue_at'] = $this->issueAt;
        }

        if ($this->dueAt !== null) {
            $data['due_at'] = $this->dueAt;
        }

        if ($this->tags !== null) {
            $data['tags'] = $this->tags;
        }

        if ($this->notify !== null) {
            $data['notify'] = $this->notify;
        }

        if ($this->status !== null) {
            $data['status'] = $this->status->value;
        }

        return $data;
    }
}
