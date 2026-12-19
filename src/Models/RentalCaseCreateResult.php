<?php

declare(strict_types=1);

namespace Seventhings\Models;

/** Outcome of RentalsService::createWithResult(). */
readonly class RentalCaseCreateResult
{
    /**
     * @param string $uuid UUID of the new rental case
     * @param string[] $skippedObjectUuids referenced objects that were not
     *     reservable and therefore not added; empty when the server sent no
     *     body or every object was reserved
     */
    public function __construct(
        public string $uuid,
        public array $skippedObjectUuids = [],
    ) {}
}
