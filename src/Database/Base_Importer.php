<?php
/**
 * Base data importer.
 *
 * @package HejChris\Location
 */

declare(strict_types=1);

namespace HejChris\Location\Database;

use HejChris\Location\Places\Place_Type;
use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * Imports data/places-base.tsv.gz: countries, regions and capitals.
 *
 * Small enough (a few thousand rows) for a single request. Also used by the
 * full import, which always contains the base data.
 */
final class Base_Importer {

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
		$gz   = is_readable( $path ) ? gzopen( $path, 'rb' ) : false;

		if ( false === $gz ) {
			throw new RuntimeException( 'The base data file is missing.' );
		}

		$count = 0;
		while ( true ) {
			$line = gzgets( $gz );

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

		gzclose( $gz );

		return $count;
	}

	/**
	 * Replaces the whole database with the base data.
	 *
	 * @return bool
	 */
	public function import_and_swap(): bool {
		try {
			Schema::create_new_tables();

			$writer = new Row_Writer( Schema::NEW );
			$count  = $this->write( $writer );
			$writer->flush();

			if ( $count <= 0 || ! Schema::swap() ) {
				Schema::drop( Schema::NEW );
				return false;
			}
		} catch ( RuntimeException ) {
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
		do_action( 'hej_location/database_updated', Status::BASE );

		return true;
	}
}
