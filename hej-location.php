<?php
/**
 * Plugin Name:       HEJ Location
 * Plugin URI:        https://github.com/christopherkurth/hej-location
 * Description:       Attaches locations to posts of any post type, with privacy-first precision settings.
 * Version:           1.0.4
 * Requires at least: 6.8
 * Requires PHP:      8.3
 * Author:            Christopher Kurth
 * Author URI:        https://christopherkurth.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       hej-location
 * Domain Path:       /languages
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

// Refuse direct requests to this file; it only makes sense inside WordPress.
defined( 'ABSPATH' ) || exit;

define( 'HEJLOCATION_VERSION', '1.0.4' );
define( 'HEJLOCATION_FILE', __FILE__ );
define( 'HEJLOCATION_PATH', plugin_dir_path( __FILE__ ) );
define( 'HEJLOCATION_URL', plugin_dir_url( __FILE__ ) );

require_once __DIR__ . '/src/Autoloader.php';

\HejChris\HejLocation\Autoloader::register();

// Template functions (hejlocation_map()); the autoloader only loads classes.
require_once __DIR__ . '/src/functions.php';

// Boot on plugins_loaded instead of at include time: every plugin is loaded
// by then, so other plugins can still remove or wrap our hooks.
add_action(
	'plugins_loaded',
	static function (): void {
		( new \HejChris\HejLocation\Plugin() )->register();
	}
);
