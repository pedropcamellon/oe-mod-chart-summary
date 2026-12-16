<?php

namespace {
    require_once __DIR__ . '/tests/mocks/SqlFunctions.php';

    if (!function_exists('xlt')) {
        function xlt($text)
        {
            return $text;
        }
    }

    if (!function_exists('add_escape_custom')) {
        function add_escape_custom($value)
        {
            return $value;
        }
    }

    if (!function_exists('xl')) {
        function xl($text)
        {
            return $text;
        }
    }

    if (!function_exists('sqlLastID')) {
        function sqlLastID()
        {
            return 0;
        }
    }
}

namespace OpenEMR\Common\Logging {
    class SystemLogger
    {
        public function error(string $message, array $context = []): void
        {
        }

        public function info(string $message, array $context = []): void
        {
        }

        public function warning(string $message, array $context = []): void
        {
        }

        public function debug(string $message, array $context = []): void
        {
        }
    }
}

namespace OpenEMR\Common\Csrf {
    class CsrfUtils
    {
        public static function collectCsrfToken(string $name = ''): string
        {
        }

        public static function verifyCsrfToken(string $token, string $name = ''): bool
        {
        }
    }
}

namespace OpenEMR\Common\Uuid {
    class UuidRegistry
    {
        public function __construct(array $options = [])
        {
        }

        public function createUuid(): string
        {
        }
    }
}

namespace Symfony\Component\EventDispatcher {
    interface EventDispatcherInterface
    {
        public function addListener(string $eventName, callable $listener, int $priority = 0): void;
    }
}

namespace OpenEMR\Core {
    class Kernel
    {
        public function getEventDispatcher(): \Symfony\Component\EventDispatcher\EventDispatcherInterface
        {
        }
    }
}

namespace OpenEMR\Events\PatientDemographics {
    class RenderEvent
    {
        public const EVENT_RENDER_POST_PAGELOAD = '';
        public const EVENT_SECTION_LIST_RENDER_AFTER = '';

        public function getPid(): int
        {
        }
    }
}

namespace OpenEMR\Menu {
    class MenuEvent
    {
        public const MENU_UPDATE = '';

        /** @return array<int, mixed> */
        public function getMenu(): array
        {
        }

        /** @param array<int, mixed> $menu */
        public function setMenu(array $menu): void
        {
        }
    }
}

namespace OpenEMR\Common\Twig {
    class TwigContainer
    {
        public function __construct(?string $templatePath = null, ?\OpenEMR\Core\Kernel $kernel = null)
        {
        }

        /** @return mixed */
        public function getTwig()
        {
        }
    }
}

namespace OpenEMR\Common\Acl {
    class AclMain
    {
        public static function aclCheckCore(string $section, string $name): bool
        {
        }
    }

    class AclExtended
    {
        /** @return array<int, string> */
        public static function aclGetGroupTitleList()
        {
        }

        /**
         * @param-out array<int, array<int, array<int, mixed>>> $permissions
         */
        public static function getGroupPermissions(string $groupTitle, array &$permissions): void
        {
        }

        public static function removeObjectAcl(string $sectionName, string $objectName): void
        {
        }

        public static function removeObjectSectionAcl(string $sectionName): void
        {
        }
    }
}

namespace OpenEMR\Gacl {
    class GaclApi
    {
        /**
         * @return int|string|false|null
         */
        public function get_object_section_section_id(
            string $sectionTitle,
            string $sectionName,
            string $objectType
        ) {
        }

        public function add_object_section(
            string $sectionTitle,
            string $sectionName,
            int $ordering,
            int $hidden,
            string $objectType
        ): void {
        }

        /**
         * @return int|string|false|null
         */
        public function get_object_id(string $sectionName, string $objectName, string $objectType)
        {
        }

        public function add_object(
            string $sectionName,
            string $objectTitle,
            string $objectName,
            int $ordering,
            int $hidden,
            string $objectType
        ): void {
        }

        /**
         * @return array<int, int>|false
         */
        public function search_acl(
            $aclId,
            $allow,
            $enabled,
            $returnValue,
            $groupTitle,
            $groupId,
            $sectionId,
            $objectId,
            $aroId
        ) {
        }

        public function append_acl(
            $aclId,
            $allow,
            $enabled,
            $returnValue,
            $groupId,
            $aco
        ): bool {
        }
    }
}
