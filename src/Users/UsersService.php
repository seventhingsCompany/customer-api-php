<?php

declare(strict_types=1);

namespace Seventhings\Users;

use Seventhings\Helpers;
use Seventhings\HttpClient;
use Seventhings\Models\UserListOptions;
use Seventhings\Models\UserListResponse;
use Seventhings\Models\UserResponse;

final class UsersService
{
    public function __construct(private readonly HttpClient $httpClient) {}

    /**
     * @deprecated The API deprecated GET /users. Use {@see listPaged()},
     *     which adds filtering and more sort fields. Filters set on $options
     *     are not sent usefully to this endpoint.
     */
    public function list(?UserListOptions $options = null): UserListResponse
    {
        $path = 'users';
        if ($options !== null) {
            $qs = $options->toQueryString();
            if ($qs !== '') {
                $path .= '?' . $qs;
            }
        }

        $response = $this->httpClient->get($path);

        return UserListResponse::fromArray($response->json());
    }

    /**
     * Returns one page of users. Supports page, perPage, sortBy (id, email,
     * firstname, lastname), order and filters on firstname, lastname,
     * display_name and email (e.g. FilterEntry::like('lastname', 'Miller'));
     * any other filter field is refused with 400.
     */
    public function listPaged(?UserListOptions $options = null): UserListResponse
    {
        $path = 'user-list';
        if ($options !== null) {
            $qs = $options->toQueryString();
            if ($qs !== '') {
                $path .= '?' . $qs;
            }
        }

        return UserListResponse::fromArray($this->httpClient->get($path)->json());
    }

    /**
     * Iterates every user across all pages, fetching one page at a time. The
     * page from $options is ignored (iteration controls it); its perPage sets
     * the page size and defaults to 100. Iteration stops on the first short
     * (or empty) page.
     *
     * @return \Generator<int, UserResponse>
     */
    public function all(?UserListOptions $options = null): \Generator
    {
        $perPage = $options?->perPage ?? Helpers::DEFAULT_PAGE_SIZE;

        for ($page = 1; ; $page++) {
            $items = $this->listPaged(new UserListOptions(
                page: $page,
                perPage: $perPage,
                sortBy: $options?->sortBy,
                order: $options?->order,
                filters: $options?->filters ?? [],
            ))->items;

            foreach ($items as $item) {
                yield $item;
            }

            if (count($items) < $perPage) {
                return;
            }
        }
    }

    public function get(string $uuid): UserResponse
    {
        $response = $this->httpClient->get('user/' . $uuid);

        return UserResponse::fromArray($response->json());
    }

    public function getById(int $id): UserResponse
    {
        $response = $this->httpClient->get('user/by-id/' . $id);

        return UserResponse::fromArray($response->json());
    }
}
