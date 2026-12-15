<?php

namespace App\Support;

/**
 * Central definition of which roles may access each portal.
 */
final class AccessRoles
{
    /**
     * Roles allowed into the Superadmin / Warehouse & Finance portal.
     */
    public const ADMIN = [
        'super-admin',
        'superadmin',
        'admin-warehouse',
        'staff',
        'administrasi',
        'management',
    ];

    /**
     * Roles allowed into the Seller portal (admins included for preview).
     */
    public const SELLER_PORTAL = [
        'seller',
        ...self::ADMIN,
    ];

    /**
     * @param  array<int, string>  $roles
     */
    public static function middleware(array $roles): string
    {
        return 'role:'.implode('|', $roles);
    }
}
