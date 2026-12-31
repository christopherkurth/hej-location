<?php
/**
 * PSR-4 autoloader.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation;

defined( 'ABSPATH' ) || exit;

/**
 * Maps the namespace HejChris\HejLocation\ to src/.
 *
 * The release ships without Composer's vendor/ folder, so the plugin brings
 * its own loader. It registers no hooks and defines no constants, so
 * uninstall.php can load it without booting the plugin.
 */
final class Autoloader {

	/**
	 * Namespace prefix handled by this loader.
	 *
	 * @var string
	 */
	private const string PREFIX = 'HejChris\\HejLocation\\';

	/**
	 * Registers the loader once.
	 *
	 * @return void
	 */
	public static function register(): void {
		static $registered = false;

		if ( $registered ) {
			return;
		}

		spl_autoload_register( array( self::class, 'load' ) );
		$registered = true;
	}

	/**
	 * Loads a class of this plugin.
	 *
	 * @param string $class_name Fully qualified class name.
	 * @return void
	 */
	public static function load( string $class_name ): void {
		// Not ours: return silently so the next registered autoloader can try.
		if ( ! str_starts_with( $class_name, self::PREFIX ) ) {
			return;
		}

		$relative = substr( $class_name, strlen( self::PREFIX ) );

		// The path is built from our own prefix and src/ only. Anything that
		// could leave the folder is rejected, so no arbitrary file can be
		// included.
		if ( 1 !== preg_match( '/^[A-Za-z0-9_\\\\]+$/', $relative ) ) {
			return;
		}

		$file = __DIR__ . '/' . str_replace( '\\', '/', $relative ) . '.php';

		if ( is_readable( $file ) ) {
			require $file;
		}
	}
}
