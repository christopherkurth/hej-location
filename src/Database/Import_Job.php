<?php
/**
 * Full dataset import job.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Database;

use HejChris\HejLocation\Jobs\Job;
use HejChris\HejLocation\Jobs\Step_Result;
use HejChris\HejLocation\Places\Place_Type;
use PclZip;
use RuntimeException;
use ZipArchive;

defined( 'ABSPATH' ) || exit;

/**
 * Imports GeoNames cities500 or cities1000 in steps.
 *
 * Phases: prepare → download → extract → import → names → swap.
 * Everything is written into the "_new" tables; the live tables stay in
 * use until the swap, so a cancelled or failed run changes nothing.
 */
final class Import_Job implements Job {

	/**
	 * Job ID.
	 *
	 * @var string
	 */
	public const string ID = 'database_import';

	/**
	 * Allowed datasets with their fixed download URL, accepted size range in
	 * bytes and approximate figures for the consent text: download size,
	 * places and space in the database (measured after an import, rounded up).
	 *
	 * The only URLs ever requested. No URL or path from a request is used.
	 *
	 * @var array<string, array{url: string, file: string, min: int, max: int, approx_mb: int, approx_places: int, approx_db_mb: int}>
	 */
	public const array DATASETS = array(
		'cities500'  => array(
			'url'           => 'https://download.geonames.org/export/dump/cities500.zip',
			'file'          => 'cities500.txt',
			'min'           => 4_000_000,
			'max'           => 80_000_000,
			'approx_mb'     => 14,
			'approx_places' => 240_000,
			'approx_db_mb'  => 95,
		),
		'cities1000' => array(
			'url'           => 'https://download.geonames.org/export/dump/cities1000.zip',
			'file'          => 'cities1000.txt',
			'min'           => 3_000_000,
			'max'           => 60_000_000,
			'approx_mb'     => 11,
			'approx_places' => 175_000,
			'approx_db_mb'  => 75,
		),
	);

	/**
	 * Largest unpacked file accepted, in bytes.
	 *
	 * @var int
	 */
	private const int MAX_UNPACKED = 300_000_000;

	/**
	 * Lines between two deadline checks.
	 *
	 * @var int
	 */
	private const int CHECK_EVERY = 500;

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return self::ID;
	}

	/**
	 * {@inheritDoc}
	 */
	public function scope(): string {
		return Job::NETWORK;
	}

	/**
	 * {@inheritDoc}
	 *
	 * Arguments: "dataset" (key of DATASETS), "file" (local ZIP or TXT
	 * instead of the download; only passed by WP-CLI).
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 *
	 * @throws RuntimeException If an argument is invalid.
	 */
	public function start( array $args ): array {
		if ( ! Engine::is_supported() ) {
			throw new RuntimeException( esc_html( Engine::notice() ) );
		}

		$dataset = isset( $args['dataset'] ) && is_string( $args['dataset'] ) ? $args['dataset'] : 'cities500';

		if ( ! isset( self::DATASETS[ $dataset ] ) ) {
			throw new RuntimeException( esc_html__( 'Unknown dataset.', 'hej-location' ) );
		}

		$file = '';
		if ( isset( $args['file'] ) && is_string( $args['file'] ) && '' !== $args['file'] ) {
			$file = (string) realpath( $args['file'] );
			if ( '' === $file || ! is_file( $file ) || ! is_readable( $file ) || ! in_array( strtolower( pathinfo( $file, PATHINFO_EXTENSION ) ), array( 'zip', 'txt' ), true ) ) {
				throw new RuntimeException( esc_html__( 'The file must be a readable ZIP or TXT file.', 'hej-location' ) );
			}
		}

		return array(
			'dataset'      => $dataset,
			'source'       => $file,
			'phase'        => 'prepare',
			'zip'          => '',
			'txt'          => '',
			'size'         => 0,
			'offset'       => 0,
			'rows'         => 0,
			'names_offset' => 0,
			'data_date'    => '',
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $data     Data.
	 * @param float                $deadline Deadline.
	 * @return Step_Result
	 *
	 * @throws RuntimeException On failure.
	 */
	public function step( array $data, float $deadline ): Step_Result {
		$phase = isset( $data['phase'] ) && is_string( $data['phase'] ) ? $data['phase'] : '';

		return match ( $phase ) {
			'prepare'  => $this->prepare( $data ),
			'download' => $this->download( $data ),
			'extract'  => $this->extract( $data ),
			'import'   => $this->import( $data, $deadline ),
			'names'    => $this->names( $data, $deadline ),
			'swap'     => $this->swap( $data ),
			default    => throw new RuntimeException( esc_html__( 'Unknown import phase.', 'hej-location' ) ),
		};
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $data Data.
	 * @return void
	 */
	public function cleanup( array $data ): void {
		Schema::drop( Schema::NEW );
		Temp_Dir::clear();
	}

	/**
	 * Phase 1: empty "_new" tables with the base data, temp folder.
	 *
	 * @param array<string, mixed> $data Data.
	 * @return Step_Result
	 */
	private function prepare( array $data ): Step_Result {
		Temp_Dir::ensure();
		Temp_Dir::clear();
		Schema::create_new_tables();

		// The full dataset always contains the base data: countries and
		// regions are not in the cities files.
		$writer = new Row_Writer( Schema::NEW );
		( new Base_Importer() )->write( $writer );
		$writer->flush();

		$data['phase'] = 'download';

		return new Step_Result( $data, false, 0.03, __( 'Downloading the place data …', 'hej-location' ) );
	}

	/**
	 * Phase 2: download the ZIP (or copy the local file).
	 *
	 * @param array<string, mixed> $data Data.
	 * @return Step_Result
	 *
	 * @throws RuntimeException If the download fails or has an unexpected size.
	 */
	private function download( array $data ): Step_Result {
		$set    = self::DATASETS[ (string) $data['dataset'] ];
		$dir    = Temp_Dir::ensure();
		$source = (string) $data['source'];

		if ( '' !== $source ) {
			$is_txt = 'txt' === strtolower( pathinfo( $source, PATHINFO_EXTENSION ) );
			$target = $dir . ( $is_txt ? $set['file'] : 'download.zip' );

			if ( ! copy( $source, $target ) ) {
				throw new RuntimeException( esc_html__( 'The local file cannot be copied.', 'hej-location' ) );
			}

			if ( $is_txt ) {
				$data['txt']       = $target;
				$data['size']      = (int) filesize( $target );
				$data['data_date'] = gmdate( 'Y-m-d', (int) filemtime( $source ) );
				$data['phase']     = 'import';

				return new Step_Result( $data, false, 0.15, __( 'Importing places …', 'hej-location' ) );
			}

			$data['zip']   = $target;
			$data['phase'] = 'extract';

			return new Step_Result( $data, false, 0.12, __( 'Unpacking …', 'hej-location' ) );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';

		// The default user agent contains the site URL. GeoNames needs no
		// information about the site, so this one request goes without it.
		$user_agent = static function ( $args, $url ) use ( $set ) {
			if ( is_array( $args ) && $set['url'] === $url ) {
				$args['user-agent'] = 'HEJ Location/' . HEJLOCATION_VERSION;
			}
			return $args;
		};

		add_filter( 'http_request_args', $user_agent, 10, 2 );
		$tmp = download_url( $set['url'], 300 );
		remove_filter( 'http_request_args', $user_agent, 10 );

		if ( is_wp_error( $tmp ) ) {
			throw new RuntimeException(
				esc_html(
					sprintf(
						/* translators: %s: error message */
						__( 'The download from GeoNames failed: %s', 'hej-location' ),
						$tmp->get_error_message()
					)
				)
			);
		}

		$size = (int) filesize( $tmp );

		if ( $size < $set['min'] || $size > $set['max'] ) {
			wp_delete_file( $tmp );
			throw new RuntimeException( esc_html__( 'The downloaded file has an unexpected size.', 'hej-location' ) );
		}

		$target = $dir . 'download.zip';

		if ( ! rename( $tmp, $target ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Moves the download within the server.
			wp_delete_file( $tmp );
			throw new RuntimeException( esc_html__( 'The download cannot be moved to the temporary folder.', 'hej-location' ) );
		}

		$data['zip']   = $target;
		$data['phase'] = 'extract';

		return new Step_Result( $data, false, 0.12, __( 'Unpacking …', 'hej-location' ) );
	}

	/**
	 * Phase 3: unpack only the expected file from the ZIP.
	 *
	 * @param array<string, mixed> $data Data.
	 * @return Step_Result
	 *
	 * @throws RuntimeException If the ZIP is damaged or lacks the file.
	 */
	private function extract( array $data ): Step_Result {
		$set    = self::DATASETS[ (string) $data['dataset'] ];
		$zip    = (string) $data['zip'];
		$dir    = Temp_Dir::path();
		$target = $dir . $set['file'];
		$mtime  = 0;

		if ( class_exists( ZipArchive::class ) ) {
			$archive = new ZipArchive();

			if ( true !== $archive->open( $zip ) ) {
				throw new RuntimeException( esc_html__( 'The ZIP file cannot be opened.', 'hej-location' ) );
			}

			$stat = $archive->statName( $set['file'] );

			if ( false === $stat || $stat['size'] > self::MAX_UNPACKED ) {
				$archive->close();
				throw new RuntimeException( esc_html__( 'The ZIP file does not contain the expected place data.', 'hej-location' ) );
			}

			// Only this one entry: no other name from the archive becomes a path.
			$ok    = $archive->extractTo( $dir, array( $set['file'] ) );
			$mtime = (int) $stat['mtime'];
			$archive->close();
		} else {
			require_once ABSPATH . 'wp-admin/includes/class-pclzip.php';

			$archive = new PclZip( $zip );
			$entries = $archive->listContent();
			$entry   = null;

			foreach ( is_array( $entries ) ? $entries : array() as $item ) {
				if ( $set['file'] === $item['filename'] ) {
					$entry = $item;
				}
			}

			if ( null === $entry || $entry['size'] > self::MAX_UNPACKED ) {
				throw new RuntimeException( esc_html__( 'The ZIP file does not contain the expected place data.', 'hej-location' ) );
			}

			$ok    = 0 !== $archive->extract( PCLZIP_OPT_BY_NAME, $set['file'], PCLZIP_OPT_PATH, $dir );
			$mtime = (int) $entry['mtime'];
		}

		wp_delete_file( $zip );

		if ( ! $ok || ! is_file( $target ) ) {
			throw new RuntimeException( esc_html__( 'The place data cannot be unpacked.', 'hej-location' ) );
		}

		$data['zip']       = '';
		$data['txt']       = $target;
		$data['size']      = (int) filesize( $target );
		$data['data_date'] = gmdate( 'Y-m-d', $mtime > 0 ? $mtime : time() );
		$data['phase']     = 'import';

		return new Step_Result( $data, false, 0.15, __( 'Importing places …', 'hej-location' ) );
	}

	/**
	 * Phase 4: import lines from the file offset until the deadline.
	 *
	 * Columns of the GeoNames dump: 0 id, 1 name, 4 lat, 5 lng, 6 feature
	 * class, 7 feature code, 8 country, 10 admin1, 14 population.
	 *
	 * @param array<string, mixed> $data     Data.
	 * @param float                $deadline Deadline.
	 * @return Step_Result
	 *
	 * @throws RuntimeException If the file cannot be read.
	 */
	private function import( array $data, float $deadline ): Step_Result {
		$path   = (string) $data['txt'];
		$handle = is_readable( $path ) ? fopen( $path, 'rb' ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Line-wise reading of a large file.

		if ( false === $handle ) {
			throw new RuntimeException( esc_html__( 'The unpacked place data cannot be read.', 'hej-location' ) );
		}

		fseek( $handle, (int) $data['offset'] );

		$writer = new Row_Writer( Schema::NEW );
		$rows   = (int) $data['rows'];
		$lines  = 0;
		$eof    = false;

		while ( true ) {
			$line = fgets( $handle );

			if ( false === $line ) {
				$eof = true;
				break;
			}

			$f = explode( "\t", $line );

			if ( count( $f ) >= 15 && 'P' === $f[6] && is_numeric( $f[0] ) && is_numeric( $f[4] ) && is_numeric( $f[5] ) ) {
				$id = (int) $f[0];
				$writer->add_place( $id, Place_Type::LOCALITY->value, $f[8], $f[10], (float) $f[4], (float) $f[5], (int) $f[14], $f[7] );
				$writer->add_name( $id, '', $f[1] );
				++$rows;
			}

			++$lines;
			if ( 0 === $lines % self::CHECK_EVERY && microtime( true ) >= $deadline ) {
				break;
			}
		}

		// Flush before the offset is taken: the stored offset must never be
		// ahead of what is in the database.
		$writer->flush();
		$data['offset'] = (int) ftell( $handle );
		$data['rows']   = $rows;
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- See fopen above.

		$size     = max( 1, (int) $data['size'] );
		$progress = 0.15 + 0.75 * min( 1.0, $data['offset'] / $size );

		if ( $eof ) {
			wp_delete_file( $path );
			$data['txt']   = '';
			$data['phase'] = 'names';

			return new Step_Result( $data, false, 0.9, __( 'Adding German and English place names …', 'hej-location' ) );
		}

		return new Step_Result(
			$data,
			false,
			$progress,
			sprintf(
				/* translators: %s: number of places */
				__( 'Importing places … %s so far', 'hej-location' ),
				number_format_i18n( $rows )
			)
		);
	}

	/**
	 * Phase 5: apply the bundled de/en name list.
	 *
	 * @param array<string, mixed> $data     Data.
	 * @param float                $deadline Deadline.
	 * @return Step_Result
	 *
	 * @throws RuntimeException If the name list cannot be read.
	 */
	private function names( array $data, float $deadline ): Step_Result {
		$path = Data_Info::path( Data_Info::NAMES_FILE );
		$file = is_readable( $path ) ? fopen( $path, 'rb' ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Reads a bundled file of this plugin line by line from an offset; WP_Filesystem has no streaming read.

		if ( false === $file ) {
			throw new RuntimeException( esc_html__( 'The bundled name list is missing.', 'hej-location' ) );
		}

		fseek( $file, (int) $data['names_offset'] );

		$writer = new Row_Writer( Schema::NEW );
		$lines  = 0;
		$eof    = false;

		while ( true ) {
			$line = fgets( $file );

			if ( false === $line ) {
				$eof = true;
				break;
			}

			$f = explode( "\t", rtrim( $line, "\r\n" ) );

			if ( 3 === count( $f ) && is_numeric( $f[0] ) ) {
				$writer->add_name( (int) $f[0], $f[1], $f[2] );
			}

			++$lines;
			if ( 0 === $lines % self::CHECK_EVERY && microtime( true ) >= $deadline ) {
				break;
			}
		}

		$writer->flush();
		$data['names_offset'] = (int) ftell( $file );
		fclose( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Pairs with the fopen() above.

		if ( ! $eof ) {
			return new Step_Result( $data, false, 0.93, __( 'Adding German and English place names …', 'hej-location' ) );
		}

		$this->delete_orphan_names();
		$data['phase'] = 'swap';

		return new Step_Result( $data, false, 0.97, __( 'Activating the new place database …', 'hej-location' ) );
	}

	/**
	 * Phase 6: swap the tables and store the status.
	 *
	 * @param array<string, mixed> $data Data.
	 * @return Step_Result
	 *
	 * @throws RuntimeException If the swap fails.
	 */
	private function swap( array $data ): Step_Result {
		$count = Schema::count_places( Schema::NEW );

		if ( $count < Data_Info::get()['base_rows'] + 1000 ) {
			throw new RuntimeException( esc_html__( 'The import is incomplete. The previous place database stays active.', 'hej-location' ) );
		}

		if ( ! Schema::swap() ) {
			throw new RuntimeException( esc_html__( 'The new place database cannot be activated. The previous one stays active.', 'hej-location' ) );
		}

		Temp_Dir::clear();

		$dataset = (string) $data['dataset'];
		Status::set( $dataset, (string) $data['data_date'], $count );

		/** This action is documented in src/Database/Base_Importer.php */
		do_action( 'hejlocation_database_updated', $dataset );

		$data['phase'] = 'done';

		return new Step_Result(
			$data,
			true,
			1.0,
			sprintf(
				/* translators: %s: number of places */
				__( 'Done. The place database now contains %s places.', 'hej-location' ),
				number_format_i18n( $count )
			)
		);
	}

	/**
	 * Removes names whose place is not in the new dataset.
	 *
	 * The name list covers cities >= 15,000, which all are in cities500 and
	 * cities1000; this only guards against a mismatching list.
	 *
	 * @return void
	 */
	private function delete_orphan_names(): void {
		global $wpdb;

		$names  = Schema::table( Schema::NAMES, Schema::NEW );
		$places = Schema::table( Schema::PLACES, Schema::NEW );

		Schema::quietly( static fn() => $wpdb->query( "DELETE n FROM `{$names}` AS n LEFT JOIN `{$places}` AS p ON p.geoname_id = n.geoname_id WHERE p.geoname_id IS NULL" ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names from constants, no input.
	}
}
