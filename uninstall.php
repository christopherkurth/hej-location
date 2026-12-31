<?php
/**
 * Uninstall entry point.
 *
 * Loaded by WordPress only when the plugin is deleted. Loads the autoloader
 * without the main plugin file, so no hooks are registered.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

// WP_UNINSTALL_PLUGIN instead of ABSPATH: it is only defined while WordPress
// runs the delete routine (wp-admin/includes/plugin.php, uninstall_plugin()),
// so a direct or accidental include cannot wipe any data.
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/src/Autoloader.php';

\HejChris\HejLocation\Autoloader::register();

\HejChris\HejLocation\Uninstall\Uninstaller::run();
