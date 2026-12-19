<?php

declare(strict_types=1);

namespace Seventhings\Tasks;

use Seventhings\Helpers;
use Seventhings\HttpClient;
use Seventhings\Models\CreateTaskRequest;
use Seventhings\Models\Enums\TaskStatus;
use Seventhings\Models\HistoryListOptions;
use Seventhings\Models\HistoryResponse;
use Seventhings\Models\ListOptions;
use Seventhings\Models\TaskHistoryEntry;
use Seventhings\Models\TaskListOptions;
use Seventhings\Models\TaskListResponse;
use Seventhings\Models\TaskResponse;
use Seventhings\Models\UpdateTaskRequest;

final class TasksService
{
    public function __construct(private readonly HttpClient $httpClient) {}

    /**
     * @deprecated The API deprecated GET /task-management/tasks. Use
     *     {@see listPaged()}, which adds pagination, filtering, sorting and
     *     tags.
     *
     * @return TaskResponse[]
     */
    public function list(?TaskListOptions $options = null): array
    {
        $path = 'task-management/tasks';
        if ($options !== null) {
            $qs = $options->toQueryString();
            if ($qs !== '') {
                $path .= '?' . $qs;
            }
        }

        $response = $this->httpClient->get($path);

        return array_map(
            fn(array $item) => TaskResponse::fromArray($item),
            $response->json(),
        );
    }

    /**
     * Returns one page of tasks. Supports page, perPage, sort and filters.
     * Filter fields: uuid, status, deadline, author, assignees,
     * reference_type, title, slug, comment, created_at and tags; any other
     * field is refused with 400. Filter by tags with
     * FilterEntry::in('tags', 'Summer festival'), which keeps tasks carrying
     * all given tags (case-insensitive); tags allow no other operator. Sort
     * directions are sent lowercase ("asc"/"desc") as the API requires.
     */
    public function listPaged(?ListOptions $options = null): TaskListResponse
    {
        $path = 'task-management/task-list';
        if ($options !== null) {
            $qs = $options->toLowercaseSortQueryString();
            if ($qs !== '') {
                $path .= '?' . $qs;
            }
        }

        return TaskListResponse::fromArray($this->httpClient->get($path)->json());
    }

    public function get(string $uuid): TaskResponse
    {
        $response = $this->httpClient->get('task-management/task/' . $uuid);

        return TaskResponse::fromArray($response->json());
    }

    public function create(CreateTaskRequest $request): string
    {
        $response = $this->httpClient->post('task-management/task', $request->toArray());

        return Helpers::uuidFromLocationHeader($response);
    }

    /** @return HistoryResponse<TaskHistoryEntry> Recorded changes, newest first. */
    public function history(string $uuid, ?HistoryListOptions $options = null): HistoryResponse
    {
        return HistoryResponse::fromArray(
            $this->httpClient->get('task-management/task/' . rawurlencode($uuid) . '/history', $options)->json(),
            TaskHistoryEntry::fromArray(...),
        );
    }

    public function update(string $uuid, UpdateTaskRequest $request): void
    {
        $this->httpClient->put('task-management/task/' . $uuid, $request->toArray());
    }

    public function delete(string $uuid): void
    {
        $this->httpClient->delete('task-management/task/' . $uuid);
    }

    public function updateStatus(string $uuid, TaskStatus $status): void
    {
        $this->httpClient->put('task-management/task/' . $uuid . '/status', [
            'status' => $status->value,
        ]);
    }
}
