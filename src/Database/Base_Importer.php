<?php
/**
 * Base data importer.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Database;

use HejChris\HejLocation\Places\Place_Type;
use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * Imports data/places-base.txt: countries, regions and capitals.
 *
 * Small enough (a few thousand rows) for a single request. Also used by the
 * full import, which always contains the base data.
 */
final class Base_Importer {

	/**
	 * Why the last import_and_swap() failed.
	 *
	 * @var string
	 */
	private string $error = '';

	/**
	 * Why the last import_and_swap() failed; empty if unknown.
	 *
	 * @return string Plain text.
	 */
	public function error(): string {
		return $this->error;
	}

	/**
	 * Writes the base data through a writer (without flushing).
	 *
	 * @param Row_Writer $writer Writer.
	 * @return int Number of places.
	 *
	 * @throws RuntimeException If the file cannot be read.
	 */
	public function write( Row_Writer $writer ): int {
		$path = Data_Info::path( Data_Info::BASE_FILE );
		$file = is_readable( $path ) ? fopen( $path, 'rb' ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Reads a bundled file of this plugin line by line; WP_Filesystem has no streaming read.

		if ( false === $file ) {
			throw new RuntimeException( 'The base data file is missing.' );
		}

		$count = 0;
		while ( true ) {
			$line = fgets( $file );

			if ( false === $line ) {
				break;
			}

			$f = explode( "\t", rtrim( $line, "\r\n" ) );

			if ( count( $f ) < 11 || null === Place_Type::tryFrom( $f[1] ) ) {
				continue;
			}

			$id = (int) $f[0];
			$writer->add_place( $id, $f[1], $f[2], $f[3], (float) $f[4], (float) $f[5], (int) $f[6], $f[7] );
			$writer->add_name( $id, '', $f[8] );
			$writer->add_name( $id, 'de', $f[9] );
			$writer->add_name( $id, 'en', $f[10] );
			++$count;
		}

		fclose( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Pairs with the fopen() above.

		return $count;
	}

	/**
	 * Replaces the whole database with the base data.
	 *
	 * @return bool
	 */
	public function import_and_swap(): bool {
		if ( ! Engine::is_supported() ) {
			return false;
		}

		$this->error = '';

		try {
			Schema::create_new_tables();

			$writer = new Row_Writer( Schema::NEW );
			$count  = $this->write( $writer );
			$writer->flush();

			if ( $count <= 0 || ! Schema::swap() ) {
				$this->error = $count <= 0 ? 'The base data file is empty.' : Schema::last_error();
				Schema::drop( Schema::NEW );
				return false;
			}
		} catch ( RuntimeException $e ) {
			$this->error = wp_specialchars_decode( $e->getMessage(), ENT_QUOTES );
			Schema::drop( Schema::NEW );
			return false;
		}

		Status::set( Status::BASE, Data_Info::get()['geonames_date'], $count );

		/**
		 * Fires after the place database was replaced.
		 *
		 * @since 0.2.0
		 *
		 * @param string $dataset Dataset now loaded.
		 */
		do_action( 'hejlocation_database_updated', Status::BASE );

		return true;
	}
}
