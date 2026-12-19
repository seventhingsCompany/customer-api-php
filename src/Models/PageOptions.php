<?php

declare(strict_types=1);

namespace Seventhings\Models;

/**
 * Plain page/per_page pagination for list endpoints that support nothing else
 * (categories, object comments). Unset values use the API defaults (page 1,
 * per_page 50).
 */
readonly class PageOptions
{
    public function __construct(
        public ?int $page = null,
        public ?int $perPage = null,
    ) {}

    public function toQueryString(): string
    {
        return http_build_query([
            'page' => $this->page,
            'per_page' => $this->perPage,
        ], '', '&', PHP_QUERY_RFC3986);
    }
}
