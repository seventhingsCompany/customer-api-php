<?php

declare(strict_types=1);

namespace Seventhings\Models\Enums;

enum UserSortBy: string
{
    case Id = 'id';
    case Email = 'email';
    /** First name (user-list endpoint only). */
    case Firstname = 'firstname';
    /** Last name (user-list endpoint only). */
    case Lastname = 'lastname';
}
