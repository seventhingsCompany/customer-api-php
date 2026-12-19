<?php

declare(strict_types=1);

namespace Seventhings\Rentals;

use Seventhings\Helpers;
use Seventhings\HttpClient;
use Seventhings\Models\CreateRentalCaseRequest;
use Seventhings\Models\HistoryListOptions;
use Seventhings\Models\HistoryResponse;
use Seventhings\Models\ListOptions;
use Seventhings\Models\RentalCaseCreateResult;
use Seventhings\Models\RentalCaseHistoryEntry;
use Seventhings\Models\RentalCaseResponse;
use Seventhings\Models\UpdateRentalCaseRequest;

final class RentalsService
{
    public function __construct(private readonly HttpClient $httpClient) {}

    /**
     * @return RentalCaseResponse[]
     */
    public function list(?ListOptions $options = null): array
    {
        $response = $this->httpClient->get('rental-management/rental-cases', $options);

        return array_map(
            fn(array $item) => RentalCaseResponse::fromArray($item),
            $response->json()['items'],
        );
    }

    public function get(string $uuid): RentalCaseResponse
    {
        $response = $this->httpClient->get('rental-management/rental-case/' . $uuid);

        return RentalCaseResponse::fromArray($response->json());
    }

    /**
     * Creates a rental case and returns its UUID. The API may skip
     * referenced objects that are not reservable; this method discards that
     * information. Use {@see createWithResult()} to learn which were skipped.
     */
    public function create(CreateRentalCaseRequest $request): string
    {
        return $this->createWithResult($request)->uuid;
    }

    /**
     * Creates a rental case and returns its UUID together with the UUIDs of
     * referenced objects the API skipped because they are not reservable
     * (the 201 body may carry skipped_object_uuids). The skipped list is
     * never null: an empty or unreadable body yields an empty list.
     */
    public function createWithResult(CreateRentalCaseRequest $request): RentalCaseCreateResult
    {
        $response = $this->httpClient->post('rental-management/rental-case', $request->toArray());
        $uuid = Helpers::uuidFromLocationUuidHeader($response);

        // The rental case exists once the 201 arrived, so an unreadable body
        // must not turn the call into an error; the skipped list stays empty.
        $skipped = [];
        if (trim($response->body) !== '') {
            try {
                $data = json_decode($response->body, true, 512, JSON_THROW_ON_ERROR);
                $list = is_array($data) ? ($data['skipped_object_uuids'] ?? null) : null;
                if (is_array($list) && array_is_list($list) && array_all($list, fn($v) => is_string($v))) {
                    $skipped = $list;
                }
            } catch (\JsonException) {
            }
        }

        return new RentalCaseCreateResult($uuid, $skipped);
    }

    /** @return HistoryResponse<RentalCaseHistoryEntry> Recorded changes, newest first. */
    public function history(string $uuid, ?HistoryListOptions $options = null): HistoryResponse
    {
        return HistoryResponse::fromArray(
            $this->httpClient->get('rental-management/rental-case/' . rawurlencode($uuid) . '/history', $options)->json(),
            RentalCaseHistoryEntry::fromArray(...),
        );
    }

    /**
     * Replaces a rental case (PUT). Send the complete state, not a partial
     * patch: omitted values may be cleared.
     */
    public function update(string $uuid, UpdateRentalCaseRequest $request): void
    {
        $this->httpClient->put('rental-management/rental-case/' . $uuid, $request->toArray());
    }

    public function delete(string $uuid): void
    {
        $this->httpClient->delete('rental-management/rental-case/' . $uuid);
    }
}
