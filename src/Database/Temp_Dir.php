<?php
/**
 * Temporary import folder.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Database;

use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * The folder for downloads and unpacked files of the import.
 *
 * In the uploads folder of the main site: the import runs once for the
 * whole network, and on multisite each site has its own uploads folder.
 * The folder is closed to web access and emptied after every run.
 */
final class Temp_Dir {

	/**
	 * Folder name below uploads.
	 *
	 * @var string
	 */
	private const string NAME = 'hej-location';

	/**
	 * Absolute path with trailing slash.
	 *
	 * @return string
	 */
	public static function path(): string {
		$switched = is_multisite() && ! is_main_site();

		if ( $switched ) {
			switch_to_blog( get_main_site_id() );
		}

		$uploads = wp_upload_dir( null, false );

		if ( $switched ) {
			restore_current_blog();
		}

		return trailingslashit( $uploads['basedir'] ) . self::NAME . '/';
	}

	/**
	 * Creates the folder with its protection files.
	 *
	 * @return string Path with trailing slash.
	 *
	 * @throws RuntimeException If the folder cannot be created.
	 */
	public static function ensure(): string {
		$path = self::path();

		if ( ! wp_mkdir_p( $path ) || ! wp_is_writable( $path ) ) {
			throw new RuntimeException( esc_html__( 'The temporary folder in the uploads folder cannot be created.', 'hej-location' ) );
		}

		// Files outside the PHP API: they protect the folder before anything
		// is downloaded into it.
		// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		if ( ! file_exists( $path . 'index.php' ) ) {
			file_put_contents( $path . 'index.php', "<?php\n// Silence is golden.\n" );
		}
		if ( ! file_exists( $path . '.htaccess' ) ) {
			file_put_contents( $path . '.htaccess', "Require all denied\nDeny from all\n" );
		}
		// phpcs:enable WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		return $path;
	}

	/**
	 * Whether the uploads folder is writable (system status).
	 *
	 * @return bool
	 */
	public static function is_writable(): bool {
		$path = self::path();

		return wp_is_writable( is_dir( $path ) ? $path : dirname( $path ) );
	}

	/**
	 * Deletes the import files, keeps the protection files.
	 *
	 * @return void
	 */
	public static function clear(): void {
		$path = self::path();

		$files = glob( $path . '*' );

		foreach ( false === $files ? array() : $files as $file ) {
			if ( is_file( $file ) && 'index.php' !== basename( $file ) ) {
				wp_delete_file( $file );
			}
		}
	}

	/**
	 * Deletes the folder completely (uninstall).
	 *
	 * @return void
	 */
	public static function remove(): void {
		$path = self::path();

		if ( ! is_dir( $path ) ) {
			return;
		}

		// Only flat files are ever written here, so no recursion is needed.
		$files = array_merge( (array) glob( $path . '*' ), (array) glob( $path . '.htaccess' ) );

		foreach ( $files as $file ) {
			if ( is_string( $file ) && is_file( $file ) ) {
				wp_delete_file( $file );
			}
		}

		rmdir( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Empty folder of this plugin; WP_Filesystem may need credentials during uninstall.
	}
}
