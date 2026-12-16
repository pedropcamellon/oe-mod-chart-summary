<?php

namespace OpenEMR\Common\Uuid;

/**
 * Mock UuidRegistry class for testing
 */
class UuidRegistry
{
    public static function uuidToBytes($uuid)
    {
        return $uuid;
    }

    public static function uuidToString($uuid)
    {
        return $uuid;
    }

    public static function getRegistryForTable($tableName)
    {
        return new self();
    }

    public function generateUuid()
    {
        return 'mock-uuid-' . uniqid();
    }
}
