<?php
/**
 * Checks the place tables: indexes, failed creation, retry, failed import and swap.
 *
 * Expected: every index stays below 191 characters; when a statement fails,
 * nothing is stored as done, nothing is printed, no request tries again, the
 * tab "Place database" shows the reason and the retry only to those who may
 * change the database, and data that was there stays.
 *
 * Works on tables with a prefix of its own ("…hltest_") and puts the status
 * options back afterwards; the real place database is not touched. Broken
 * statements are simulated through the filter "query":
 * wp eval-file tests/schema-failure.php --use-include
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

use HejChris\HejLocation\Admin\Database_Section;
use HejChris\HejLocation\Database\Base_Importer;
use HejChris\HejLocation\Database\Data_Info;
use HejChris\HejLocation\Database\Engine;
use HejChris\HejLocation\Database\Failure;
use HejChris\HejLocation\Database\Import_Job;
use HejChris\HejLocation\Database\Schema;
use HejChris\HejLocation\Database\Status;
use HejChris\HejLocation\Database\Upgrader;
use HejChris\HejLocation\Jobs\Job_Runner;
use HejChris\HejLocation\Location\Precision;
use HejChris\HejLocation\Places\GeoNames_Provider;

defined( 'ABSPATH' ) || exit;

global $wpdb;

if ( ! Engine::is_supported() ) {
	WP_CLI::error( 'The place database is not supported here.' );
}

$hejlocation_failed  = 0;
$hejlocation_cases   = 0;
$hejlocation_deny    = array();
$hejlocation_seen    = array();
$hejlocation_prefix  = $wpdb->base_prefix;
$hejlocation_options = array( Schema::VERSION_OPTION, Status::OPTION, Failure::OPTION, Job_Runner::STATE_PREFIX . Import_Job::ID );
$hejlocation_stored  = array_map( 'get_site_option', array_combine( $hejlocation_options, $hejlocation_options ) );

$hejlocation_check = static function ( bool $ok, string $label ) use ( &$hejlocation_failed, &$hejlocation_cases ): void {
	++$hejlocation_cases;
	$hejlocation_failed += $ok ? 0 : 1;
	WP_CLI::log( ( $ok ? '  ok    ' : '  FAIL  ' ) . $label );
};

$hejlocation_clean = static function () use ( &$hejlocation_deny, $hejlocation_prefix, $hejlocation_stored ): void {
	global $wpdb;

	// Never the real tables, whatever went wrong before.
	if ( ! str_ends_with( $wpdb->base_prefix, 'hltest_' ) ) {
		return;
	}
	$hejlocation_deny = array();
	Schema::drop_all();
	$wpdb->base_prefix = $hejlocation_prefix;
	foreach ( $hejlocation_stored as $name => $value ) {
		if ( false === $value ) {
			delete_site_option( $name );
		} else {
			update_site_option( $name, $value );
		}
	}
	delete_site_transient( Schema::SIZE_CACHE );
	delete_site_transient( 'hejlocation_db_upgrade_lock' );
};
register_shutdown_function( $hejlocation_clean );
// WordPress ends the script in its own shutdown function after an uncaught error, before ours.
set_exception_handler(
	static function ( Throwable $error ) use ( $hejlocation_clean ): void {
		$hejlocation_clean();
		throw $error;
	}
);

// Turns the statements named in $hejlocation_deny into ones the database refuses.
add_filter(
	'query',
	static function ( $query ) use ( &$hejlocation_deny, &$hejlocation_seen ) {
		if ( is_string( $query ) && str_contains( $query, 'hltest_' ) ) {
			$hejlocation_seen[] = $query;
			foreach ( $hejlocation_deny as $pattern ) {
				if ( 1 === preg_match( $pattern, $query ) ) {
					return 'DENIED BY TEST';
				}
			}
		}
		return $query;
	}
);

/**
 * Starts a case without tables and without a stored state.
 *
 * @param string[] $deny Patterns of the statements to refuse.
 * @return void
 */
$hejlocation_reset = static function ( array $deny ) use ( &$hejlocation_deny, &$hejlocation_seen, $hejlocation_options ): void {
	$hejlocation_deny = array();
	Schema::drop_all();
	array_map( 'delete_site_option', $hejlocation_options );
	delete_site_transient( 'hejlocation_db_upgrade_lock' );
	$hejlocation_deny = $deny;
	$hejlocation_seen = array();
};

/**
 * Runs a task and returns what it printed; WordPress prints database errors with WP_DEBUG_DISPLAY.
 *
 * @param callable(): mixed $task Task.
 * @return string
 */
$hejlocation_output = static function ( callable $task ): string {
	global $wpdb;

	$before = $wpdb->show_errors( true );
	ob_start();
	$task();
	$output = (string) ob_get_clean();
	$wpdb->show_errors( $before );

	return $output;
};

$hejlocation_admin = (int) ( is_multisite()
	? get_user_by( 'login', get_super_admins()[0] )->ID
	: ( get_users(
		array(
			'role'   => 'administrator',
			'fields' => 'ID',
			'number' => 1,
		)
	)[0] ?? 0 ) );
// On a single site the name of the capability field follows the prefix changed below.
add_filter( 'user_has_cap', static fn( array $caps, array $needed, array $args ): array => $hejlocation_admin === (int) $args[1] ? array( 'manage_options' => true ) + $caps : $caps, 10, 3 );

$wpdb->base_prefix = $hejlocation_prefix . 'hltest_';

WP_CLI::log( 'Tables and indexes' );
$hejlocation_reset( array() );
$hejlocation_check( Schema::install() && Schema::exists() && Schema::VERSION === get_site_option( Schema::VERSION_OPTION ), 'install() creates both tables and stores the version' );
Schema::create_new_tables();
foreach ( array( Schema::PLACES, Schema::NAMES ) as $hejlocation_base ) {
	foreach ( array( '', Schema::NEW ) as $hejlocation_suffix ) {
		$hejlocation_table = Schema::table( $hejlocation_base, $hejlocation_suffix );
		$hejlocation_rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT s.INDEX_NAME AS name, SUM( COALESCE( s.SUB_PART, c.CHARACTER_MAXIMUM_LENGTH, 0 ) ) AS chars, SUM( COALESCE( s.SUB_PART * 4, c.CHARACTER_MAXIMUM_LENGTH * 4, 8 ) ) AS bytes FROM information_schema.STATISTICS AS s INNER JOIN information_schema.COLUMNS AS c ON c.TABLE_SCHEMA = s.TABLE_SCHEMA AND c.TABLE_NAME = s.TABLE_NAME AND c.COLUMN_NAME = s.COLUMN_NAME WHERE s.TABLE_SCHEMA = DATABASE() AND s.TABLE_NAME = %s GROUP BY s.INDEX_NAME', $hejlocation_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Test.
		$hejlocation_check( count( $hejlocation_rows ) >= 2, "$hejlocation_table has its indexes" );
		foreach ( $hejlocation_rows as $hejlocation_row ) {
			$hejlocation_check( (int) $hejlocation_row->chars < 191 && (int) $hejlocation_row->bytes <= 767, sprintf( '%s: %d characters, at most %d bytes', $hejlocation_row->name, $hejlocation_row->chars, $hejlocation_row->bytes ) );
		}
	}
}

$hejlocation_provider = new GeoNames_Provider();
$hejlocation_tab      = static function (): void {
	require_once ABSPATH . 'wp-admin/includes/template.php';
	( new Database_Section() )->render();
};

foreach ( array(
	'both tables'      => array( '/^CREATE TABLE/' ),
	'only the names'   => array( '/^CREATE TABLE \S+place_names /' ),
	'only the places'  => array( '/^CREATE TABLE \S+places /' ),
	'a missing column' => array(),
) as $hejlocation_label => $hejlocation_patterns ) {
	WP_CLI::log( 'Creation fails: ' . $hejlocation_label );
	$hejlocation_reset( $hejlocation_patterns );
	if ( array() === $hejlocation_patterns ) {
		$wpdb->query( 'CREATE TABLE `' . Schema::table( Schema::NAMES ) . '` ( geoname_id bigint unsigned NOT NULL, lang varchar(7) NOT NULL, name varchar(200) NOT NULL, PRIMARY KEY (geoname_id, lang) )' ); // phpcs:ignore WordPress.DB -- Test.
		$hejlocation_deny = array( '/^ALTER TABLE/' );
	}

	$hejlocation_text = $hejlocation_output( array( Upgrader::class, 'maybe_upgrade' ) );
	$hejlocation_check( '' === $hejlocation_text, 'nothing is printed' . $hejlocation_text );
	$hejlocation_check( false === get_site_option( Schema::VERSION_OPTION ) && null === Status::get(), 'nothing is stored as done' );
	$hejlocation_check( str_contains( Failure::get()['error'] ?? '', 'DENIED' ), 'the message of the database is stored' );
	$hejlocation_check( array() === preg_grep( '/^INSERT|_new/', $hejlocation_seen ), 'no import was tried' );

	$hejlocation_seen = array();
	$hejlocation_text = $hejlocation_output(
		static function () use ( $hejlocation_provider, $hejlocation_check ): void {
			Upgrader::maybe_upgrade();
			$hejlocation_check( array() === $hejlocation_provider->search( 'Lisbon', 'en', 5 ) && null === $hejlocation_provider->reverse( 38.7, -9.1, 'en', Precision::LOCALITY ) && null === $hejlocation_provider->get( '2267057', 'en' ), 'searches answer empty' );
		}
	);
	$hejlocation_check( '' === $hejlocation_text && array() === $hejlocation_seen, 'the next request tries nothing and queries nothing' );

	wp_set_current_user( $hejlocation_admin );
	$hejlocation_text = $hejlocation_output( $hejlocation_tab );
	$hejlocation_check( str_contains( $hejlocation_text, 'hejlocation_retry_db' ) && str_contains( $hejlocation_text, 'DENIED' ) && ! str_contains( $hejlocation_text, 'data-hej-action="start"' ) && ! str_contains( $hejlocation_text, 'wpdberror' ), 'the tab shows reason and retry, no import, no raw error' );
	wp_set_current_user( 0 );
	$hejlocation_text = $hejlocation_output( $hejlocation_tab );
	$hejlocation_check( ! str_contains( $hejlocation_text, 'hejlocation_retry_db' ) && ! str_contains( $hejlocation_text, 'DENIED' ), 'without the capability it shows neither' );
}

WP_CLI::log( 'Retry' );
$hejlocation_check( ! Upgrader::retry() && null !== Failure::get(), 'still broken: the failure stays' );
$hejlocation_deny = array();
$hejlocation_check( Upgrader::retry() && null === Failure::get() && Schema::is_ready(), 'repaired: tables and base data are there' );
$hejlocation_rows = Data_Info::get()['base_rows'];
$hejlocation_check( Schema::count_places() === $hejlocation_rows && Status::BASE === ( Status::get()['dataset'] ?? '' ), "$hejlocation_rows places" );
$hejlocation_check( in_array( 'Lisbon', array_column( $hejlocation_provider->search( 'lisb', 'en', 5 ), 'name' ), true ), 'the search finds Lisbon' );
$hejlocation_table = Schema::table( Schema::NAMES );
$hejlocation_row   = $wpdb->get_row( "EXPLAIN SELECT geoname_id FROM `{$hejlocation_table}` WHERE lang IN ( 'en', '' ) AND search_key LIKE 'lisb%'" ); // phpcs:ignore WordPress.DB -- Test.
$hejlocation_check( 'lang_search' === $hejlocation_row->key && 'range' === $hejlocation_row->type, 'the search uses the index lang_search' );
wp_set_current_user( $hejlocation_admin );
$hejlocation_text = $hejlocation_output( $hejlocation_tab );
$hejlocation_check( ! str_contains( $hejlocation_text, 'hejlocation_retry_db' ) && str_contains( $hejlocation_text, 'data-hej-action="start"' ), 'the tab offers the import again' );

foreach ( array(
	'the import tables' => '/^CREATE TABLE \S+_new /',
	'the rows'          => '/^INSERT/',
	'the swap'          => '/^RENAME TABLE/',
) as $hejlocation_label => $hejlocation_pattern ) {
	WP_CLI::log( 'Import fails: ' . $hejlocation_label );
	$hejlocation_deny     = array( $hejlocation_pattern );
	$hejlocation_importer = new Base_Importer();
	$hejlocation_result   = null;
	$hejlocation_text     = $hejlocation_output(
		static function () use ( $hejlocation_importer, &$hejlocation_result ): void {
			$hejlocation_result = $hejlocation_importer->import_and_swap();
		}
	);
	$hejlocation_check( false === $hejlocation_result && '' === $hejlocation_text && '' !== $hejlocation_importer->error(), 'reported, not printed: ' . $hejlocation_importer->error() );
	$hejlocation_deny = array();
	$hejlocation_check( Schema::exists() && Schema::count_places() === $hejlocation_rows, 'the old data stays' );
	$hejlocation_check( 0 === Schema::count_places( Schema::NEW ) && null === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( Schema::table( Schema::PLACES, Schema::NEW ) ) ) ), 'no half-filled tables are left' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Test.
}

WP_CLI::log( 'Base data cannot be written after an update' );
delete_site_option( Status::OPTION );
Schema::drop( '' );
Schema::install();
$hejlocation_deny = array( '/^INSERT/' );
$hejlocation_text = $hejlocation_output( array( Upgrader::class, 'maybe_upgrade' ) );
$hejlocation_seen = array();
Upgrader::maybe_upgrade();
$hejlocation_check( '' === $hejlocation_text && null !== Failure::get() && null === Status::get() && array() === $hejlocation_seen, 'stored as a failure, not repeated' );

WP_CLI::log( 'Full import' );
$hejlocation_deny   = array( '/^CREATE TABLE \S+_new /' );
$hejlocation_runner = new Job_Runner( new Import_Job() );
$hejlocation_state  = array();
$hejlocation_text   = $hejlocation_output(
	static function () use ( $hejlocation_runner, &$hejlocation_state ): void {
		$hejlocation_runner->start( array( 'dataset' => 'cities500' ) );
		$hejlocation_state = $hejlocation_runner->step();
	}
);
$hejlocation_check( '' === $hejlocation_text && Job_Runner::FAILED === ( $hejlocation_state['status'] ?? '' ) && str_contains( $hejlocation_state['error'], 'DENIED' ), 'stops before the download: ' . ( $hejlocation_state['error'] ?? '' ) );

wp_set_current_user( 0 );
$hejlocation_clean();
$hejlocation_check( array_map( 'get_site_option', array_combine( $hejlocation_options, $hejlocation_options ) ) === $hejlocation_stored, 'the stored state is as before' );

if ( $hejlocation_failed > 0 ) {
	WP_CLI::error( "$hejlocation_failed of $hejlocation_cases checks failed." );
}

WP_CLI::success( "All $hejlocation_cases checks passed." );
