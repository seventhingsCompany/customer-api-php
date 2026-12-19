<?php

declare(strict_types=1);

namespace Seventhings\Objects;

use Seventhings\Helpers;
use Seventhings\HttpClient;
use Seventhings\Models\Fields;
use Seventhings\Models\HistoryListOptions;
use Seventhings\Models\HistoryResponse;
use Seventhings\Models\ListOptions;
use Seventhings\Models\ObjectCommentInput;
use Seventhings\Models\ObjectCommentListResponse;
use Seventhings\Models\PageOptions;
use Seventhings\Models\PagedHistoryResponse;
use Seventhings\Response;

final class ObjectsService
{
    public function __construct(private readonly HttpClient $httpClient) {}

    public function list(?ListOptions $options = null): array
    {
        return $this->httpClient->get('objects', $options)->json()['items'];
    }

    /**
     * Iterates every object across all pages as type-safe {@see Fields}
     * wrappers, fetching one page at a time. The page from $options is ignored
     * (iteration controls it); its perPage sets the page size and defaults to
     * 100. Iteration stops on the first short (or empty) page.
     *
     * @return \Generator<int, Fields>
     */
    public function all(?ListOptions $options = null): \Generator
    {
        $perPage = $options?->perPage ?? Helpers::DEFAULT_PAGE_SIZE;

        for ($page = 1; ; $page++) {
            $items = $this->list(new ListOptions(
                page: $page,
                perPage: $perPage,
                sort: $options?->sort ?? [],
                filters: $options?->filters ?? [],
            ));

            foreach ($items as $item) {
                yield new Fields($item);
            }

            if (count($items) < $perPage) {
                return;
            }
        }
    }

    public function count(?ListOptions $options = null): int
    {
        return $this->httpClient->get('objects/count', $options)->json()['count'];
    }

    public function create(array $fields): string
    {
        $response = $this->httpClient->post('object', $fields);

        return Helpers::uuidFromLocationHeader($response);
    }

    public function get(string $uuid): array
    {
        return $this->httpClient->get('object/' . $uuid)->json();
    }

    /**
     * Gets an object by scancode, including archived objects.
     * Pass the barcode unescaped; it is encoded as a single path segment.
     */
    public function getByBarcode(string $barcode): array
    {
        return $this->httpClient->get('object/by-barcode/' . rawurlencode($barcode))->json();
    }

    /**
     * Returns recorded changes, newest first. Dynamic event maps preserve all
     * asset, task, rental_case, and object_merge payload fields.
     *
     * @deprecated The API deprecated GET /object/{uuid}/history. Use
     *     {@see pagedHistory()}, which avoids the expensive total count.
     *
     * @return HistoryResponse<array<string, mixed>>
     */
    public function history(string $uuid, ?HistoryListOptions $options = null): HistoryResponse
    {
        return HistoryResponse::fromArray(
            $this->httpClient->get('object/' . rawurlencode($uuid) . '/history', $options)->json(),
            fn(array $item) => $item,
        );
    }

    /**
     * Returns one page of object changes, newest first. Unlike
     * {@see history()} it reports `hasMore` instead of a total. The API
     * allows at most 200 entries per page.
     *
     * @return PagedHistoryResponse<array<string, mixed>>
     */
    public function pagedHistory(string $uuid, ?HistoryListOptions $options = null): PagedHistoryResponse
    {
        return PagedHistoryResponse::fromArray(
            $this->httpClient->get('object/' . rawurlencode($uuid) . '/paged-history', $options)->json(),
            fn(array $item) => $item,
        );
    }

    /** Returns one page of the comments on an object. */
    public function listComments(string $objectUuid, ?PageOptions $options = null): ObjectCommentListResponse
    {
        return ObjectCommentListResponse::fromArray(
            $this->httpClient->get($this->commentsPath($objectUuid), $options)->json(),
        );
    }

    /**
     * Writes a comment on an object and returns the new comment's UUID
     * (Location-UUID header, falling back to Location). The text must not be
     * empty.
     */
    public function createComment(string $objectUuid, ObjectCommentInput $input): string
    {
        $response = $this->httpClient->post($this->commentsPath($objectUuid), $input->toArray());

        return Helpers::uuidFromLocationUuidHeader($response);
    }

    public function deleteComment(string $objectUuid, string $commentUuid): void
    {
        $this->httpClient->delete($this->commentPath($objectUuid, $commentUuid));
    }

    /** Marks a comment as resolved (PUT .../resolution). */
    public function resolveComment(string $objectUuid, string $commentUuid): void
    {
        $this->httpClient->put($this->commentPath($objectUuid, $commentUuid) . '/resolution');
    }

    /** Reopens a resolved comment (DELETE .../resolution). */
    public function reopenComment(string $objectUuid, string $commentUuid): void
    {
        $this->httpClient->delete($this->commentPath($objectUuid, $commentUuid) . '/resolution');
    }

    private function commentsPath(string $objectUuid): string
    {
        return 'object/' . rawurlencode($objectUuid) . '/comments';
    }

    private function commentPath(string $objectUuid, string $commentUuid): string
    {
        return $this->commentsPath($objectUuid) . '/' . rawurlencode($commentUuid);
    }

    public function patch(string $uuid, array $fields): void
    {
        $this->httpClient->patch('object/' . $uuid, $fields);
    }

    public function delete(string $uuid): void
    {
        $this->httpClient->delete('object/' . $uuid);
    }

    public function archive(string $uuid): void
    {
        $this->httpClient->post('object/' . $uuid . '/archive');
    }

    public function unarchive(string $uuid): void
    {
        $this->httpClient->post('object/' . $uuid . '/unarchive');
    }

    /**
     * @param \Seventhings\Models\FileAttachment[] $attachments
     */
    public function addFiles(string $uuid, array $attachments): Response
    {
        return $this->httpClient->post(
            'object/' . $uuid . '/add-file',
            array_map(fn($a) => $a->toArray(), $attachments),
        );
    }

    /**
     * @param \Seventhings\Models\FileAttachment[] $attachments
     */
    public function removeFiles(string $uuid, array $attachments): Response
    {
        return $this->httpClient->post(
            'object/' . $uuid . '/remove-file',
            array_map(fn($a) => $a->toArray(), $attachments),
        );
    }
}
