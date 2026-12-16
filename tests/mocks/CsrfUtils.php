<?php

namespace OpenEMR\Common\Csrf;

/**
 * Mock CsrfUtils class for testing
 */
class CsrfUtils
{
    /**
     * Verify CSRF token
     *
     * @param string $token CSRF token to verify
     * @return bool True if token is valid, false otherwise
     */
    public static function verifyCsrfToken($token)
    {
        // For testing, consider 'valid_token' as valid
        return $token === 'valid_token';
    }

    /**
     * Collect CSRF token
     *
     * @return string CSRF token
     */
    public static function collectCsrfToken()
    {
        // For testing, always return a test token
        return 'test_csrf_token';
    }
}
