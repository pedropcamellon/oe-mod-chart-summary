<?php

/**
 * Module setup forwarder.
 *
 * Keeps Module Manager gear integration intact while routing all configuration
 * rendering through the canonical public controller entrypoint.
 */

$_GET['action'] = 'config';
require_once __DIR__ . '/public/index.php';
