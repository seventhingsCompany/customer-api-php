<?php

declare(strict_types=1);

namespace Seventhings\Models;

use Seventhings\Models\Enums\UserSortBy;
use Seventhings\Models\Enums\UserSortOrder;

readonly class UserListOptions
{
    /**
     * @param FilterEntry[] $filters narrow the list by firstname, lastname,
     *     display_name or email, e.g. FilterEntry::like('lastname', 'Miller');
     *     supported by UsersService::listPaged() only
     */
    public function __construct(
        public ?int $page = null,
        public ?int $perPage = null,
        public ?UserSortBy $sortBy = null,
        public ?UserSortOrder $order = null,
        public array $filters = [],
    ) {}

    public function toQueryString(): string
    {
        $parts = [];

        if ($this->page !== null) {
            $parts[] = 'page=' . $this->page;
        }

        if ($this->perPage !== null) {
            $parts[] = 'per_page=' . $this->perPage;
        }

        if ($this->sortBy !== null) {
            $parts[] = 'sort_by=' . rawurlencode($this->sortBy->value);
        }

        if ($this->order !== null) {
            $parts[] = 'order=' . rawurlencode($this->order->value);
        }

        array_push($parts, ...FilterEntry::toQueryParts($this->filters));

        return implode('&', $parts);
    }
}
