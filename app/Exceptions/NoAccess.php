<?php

namespace App\Exceptions;

use App\Support\Access;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** The signed-in user lacks a permission. Shown as a friendly no-access page, not a bare 403. */
class NoAccess extends HttpException
{
    public function __construct(public readonly string $permission)
    {
        parent::__construct(403, 'You do not have permission: '.$permission);
    }

    /** Roles that would give access, for the message on the page. */
    public function roles(): array
    {
        return array_slice(Access::rolesFor($this->permission), 0, 3);
    }
}
