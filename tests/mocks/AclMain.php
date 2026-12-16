<?php

namespace OpenEMR\Common\Acl;

class AclMain
{
    public static bool $allow = true;

    public static function aclCheckCore($category, $permission): bool
    {
        return self::$allow;
    }
}
