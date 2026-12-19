<?php

declare(strict_types=1);

namespace Seventhings\Categories;

use Seventhings\HttpClient;
use Seventhings\Models\CategoryListResponse;
use Seventhings\Models\PageOptions;

final class CategoriesService
{
    public function __construct(private readonly HttpClient $httpClient) {}

    /** Returns one page of the categories an object can have. */
    public function list(?PageOptions $options = null): CategoryListResponse
    {
        return CategoryListResponse::fromArray($this->httpClient->get('categories', $options)->json());
    }
}
