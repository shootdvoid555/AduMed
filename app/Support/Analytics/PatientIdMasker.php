<?php

namespace App\Support\Analytics;

use App\Support\Rbac\Role;

final class PatientIdMasker
{
    /** Roles allowed to see full patient IDs. Every reveal is audit logged. */
    public const REVEAL_ROLES = [Role::DIRECTOR, Role::SUPER_ADMIN];

    /**
     * First four and last two characters with asterisks between, for example
     * 2023***91. Short IDs keep one character on each side so the result never
     * equals the original.
     */
    public static function mask(string $id): string
    {
        $length = mb_strlen($id);

        if ($length <= 2) {
            return str_repeat('*', max($length, 1));
        }

        if ($length <= 6) {
            return mb_substr($id, 0, 1).str_repeat('*', $length - 2).mb_substr($id, -1);
        }

        return mb_substr($id, 0, 4).str_repeat('*', $length - 6).mb_substr($id, -2);
    }

    public static function canReveal(?string $role): bool
    {
        return $role !== null && in_array($role, self::REVEAL_ROLES, true);
    }
}
