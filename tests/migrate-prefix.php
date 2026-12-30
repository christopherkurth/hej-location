<?php
/**
 * Checks bin/migrate-prefix.php with sample data in the form of 1.0.3.
 *
 * Expected: the dry run changes nothing; the run renames everything, keeps
 * serialized data valid and leaves the dynamic tags of Bricks alone; a second
 * run changes nothing; an existing new key is reported and not overwritten;
 * differing figures and conflicts end with an error.
 *
 * The migration works on the whole site, so this runs only on a temporary
 * one without data of HEJ Location, and only with the argument that says so:
 * wp eval-file tests/migrate-prefix.php temporary-site --use-include
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery, WordPress.DB.PreparedSQL -- Rows as the old version left them, on a temporary site.

defined( 'ABSPATH' ) || exit;

global $wpdb;

if ( ! in_array( 'temporary-site', isset( $args ) && is_array( $args ) ? $args : array(), true ) ) {
	WP_CLI::error( 'This test migrates the whole site. Run it on a temporary site with the argument "temporary-site".' );
}

$hejlocation_old = 'hej_' . 'location'; // phpcs:ignore Generic.Strings.UnnecessaryStringConcat -- So a search for the old name finds only real uses.
$hejlocation_any = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key LIKE %s OR meta_key LIKE %s", '%' . $wpdb->esc_like( $hejlocation_old ) . '%', $wpdb->esc_like( '_hejlocation_' ) . '%' ) )
	+ (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name = 'hejlocation_settings'", '%' . $wpdb->esc_like( $hejlocation_old ) . '%' ) );

if ( $hejlocation_any > 0 ) {
	WP_CLI::error( 'This site has data of HEJ Location. Use an empty temporary site.' );
}

$hejlocation_failed = 0;
$hejlocation_cases  = 0;
$hejlocation_ids    = array();
$hejlocation_keep   = array(
	'sidebars_widgets' => get_option( 'sidebars_widgets' ),
	'widget_text'      => get_option( 'widget_text' ),
	'widget_block'     => get_option( 'widget_block' ),
);

$hejlocation_check = static function ( bool $ok, string $label ) use ( &$hejlocation_failed, &$hejlocation_cases ): void {
	++$hejlocation_cases;
	$hejlocation_failed += $ok ? 0 : 1;
	WP_CLI::log( ( $ok ? '  ok    ' : '  FAIL  ' ) . $label );
};

$hejlocation_clean = static function () use ( &$hejlocation_ids, $hejlocation_keep, $hejlocation_old ): void {
	global $wpdb;

	foreach ( $hejlocation_ids as $id ) {
		wp_delete_post( $id, true );
	}
	$hejlocation_ids = array();
	foreach ( array( $hejlocation_old, 'hejlocation' ) as $prefix ) {
		foreach ( array( $prefix . '_settings', $prefix . '_current', 'widget_' . $prefix . '_map', 'bricks_' . 'hltest' ) as $name ) { // phpcs:ignore Generic.Strings.UnnecessaryStringConcat -- Readable next to the others.
			delete_option( $name );
		}
		delete_metadata( 'user', 0, $prefix . '_db_notice_dismissed', '', true );
	}
	foreach ( $hejlocation_keep as $name => $value ) {
		if ( false === $value ) {
			delete_option( $name );
		} else {
			update_option( $name, $value );
		}
	}
	delete_transient( $hejlocation_old . '_stats' );
	$wpdb->query( 'DROP TABLE IF EXISTS `' . $wpdb->base_prefix . $hejlocation_old . '_places_old`' );
	wp_cache_flush();
};
register_shutdown_function( $hejlocation_clean );
// WordPress ends the script in its own shutdown function after an uncaught error, before ours.
set_exception_handler(
	static function ( Throwable $error ) use ( $hejlocation_clean ): void {
		$hejlocation_clean();
		throw $error;
	}
);

/**
 * Runs the migration as its own process, without the plugin.
 *
 * @param string $arguments Arguments.
 * @return array{0: int, 1: string} Exit code and output.
 */
$hejlocation_migrate = static function ( string $arguments ): array {
	$result = WP_CLI::runcommand(
		'eval-file ' . escapeshellarg( dirname( __DIR__ ) . '/bin/migrate-prefix.php' ) . ' ' . $arguments . ' --use-include --skip-plugins=hej-location',
		array(
			'launch'     => true,
			'return'     => 'all',
			'exit_error' => false,
		)
	);
	wp_cache_flush();

	if ( str_contains( $result->stderr, 'installed files' ) ) {
		WP_CLI::error( trim( $result->stderr ) );
	}

	return array( (int) $result->return_code, $result->stdout . $result->stderr );
};

/**
 * All rows of the tables the migration writes, for a comparison.
 *
 * @return string
 */
$hejlocation_state = static function (): string {
	global $wpdb;

	return md5(
		(string) wp_json_encode(
			array(
				$wpdb->get_results( "SELECT * FROM {$wpdb->postmeta} ORDER BY meta_id" ),
				$wpdb->get_results( "SELECT * FROM {$wpdb->usermeta} ORDER BY umeta_id" ),
				$wpdb->get_results( "SELECT ID, post_content, post_modified FROM {$wpdb->posts} ORDER BY ID" ),
				$wpdb->get_results( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name NOT LIKE '%transient%' AND option_name <> 'cron' ORDER BY option_id" ),
			)
		)
	);
};

// Post 0: public, 1: private, 2: contradicting, 3: only foreign Geodata, 4: attachment.
foreach ( array( '1', '0', '1', null, null ) as $hejlocation_index => $hejlocation_public ) {
	$hejlocation_id    = (int) wp_insert_post(
		array(
			'post_title'     => 'HEJ Location test',
			'post_type'      => 4 === $hejlocation_index ? 'attachment' : 'post',
			'post_status'    => 4 === $hejlocation_index ? 'inherit' : 'draft',
			'post_mime_type' => 4 === $hejlocation_index ? 'image/jpeg' : '',
			'post_content'   => "ä [{$hejlocation_old}_map region=\"world\"] [[{$hejlocation_old}_current]] {$hejlocation_old}_map {{$hejlocation_old}_place} [{$hejlocation_old}_mapping]",
		)
	);
	$hejlocation_ids[] = $hejlocation_id;
	$hejlocation_meta  = null === $hejlocation_public ? array() : array(
		"_{$hejlocation_old}_exact"  => maybe_serialize(
			array(
				'lat' => 38.72,
				'lng' => -9.14,
			)
		),
		"_{$hejlocation_old}_set_by" => '1',
		'geo_public'                 => $hejlocation_public,
	);
	if ( 4 === $hejlocation_index ) {
		$hejlocation_meta = array( "_{$hejlocation_old}_gps" => 'a:0:{}' );
	}
	foreach ( $hejlocation_meta as $hejlocation_key => $hejlocation_value ) {
		$wpdb->insert(
			$wpdb->postmeta,
			array(
				'post_id'    => $hejlocation_id,
				'meta_key'   => $hejlocation_key,
				'meta_value' => $hejlocation_value,
			)
		);
	}
}
$wpdb->insert(
	$wpdb->postmeta,
	array(
		'post_id'    => $hejlocation_ids[2],
		'meta_key'   => 'geo_public',
		'meta_value' => '0',
	)
);
$hejlocation_page = array(
	array(
		'name'     => 'hej-location-map',
		'settings' => array( 'text' => "ü [{$hejlocation_old}_map] {{$hejlocation_old}_place}" ),
	),
	array(
		'name'     => 'code',
		'settings' => array(
			'code'      => "<?php echo do_shortcode( '[{$hejlocation_old}_map]' );",
			'signature' => 'abc',
		),
	),
);
$hejlocation_sets = array( 'post_types' => array( 'post' ) );
update_post_meta( $hejlocation_ids[0], '_bricks_page_content_2', $hejlocation_page );
update_option( 'bricks_hltest', $hejlocation_page );
update_option( $hejlocation_old . '_settings', $hejlocation_sets );
update_option( $hejlocation_old . '_current', array( 'rev' => 3 ) );
update_option( "widget_{$hejlocation_old}_map", array( 2 => array( 'title' => 'Map' ) ) );
update_option( 'widget_text', array( 3 => array( 'text' => "äöü [{$hejlocation_old}_current]" ) ) );
update_option( 'widget_block', array( 4 => array( 'content' => "<!-- wp:legacy-widget {\"idBase\":\"{$hejlocation_old}_map\"} /-->" ) ) );
update_option( 'sidebars_widgets', array( 'sidebar-1' => array( 'text-3', $hejlocation_old . '_map-2' ) ) );
update_user_meta( 1, $hejlocation_old . '_db_notice_dismissed', 1 );
set_transient( $hejlocation_old . '_stats', 1, 99 );
$wpdb->query( 'CREATE TABLE `' . $wpdb->base_prefix . $hejlocation_old . '_places_old` ( id int )' );
// WordPress leaves an empty option for a registered widget after the first request.
update_option( 'widget_hejlocation_map', array( '_multiwidget' => 1 ) );

$hejlocation_version = get_option( 'hejlocation_version' );
update_option( 'hejlocation_version', '1.0.4' );

$hejlocation_network = is_multisite() ? ' network' : '';

WP_CLI::log( 'Dry run' );
$hejlocation_before                     = $hejlocation_state();
[ $hejlocation_code, $hejlocation_out ] = $hejlocation_migrate( trim( $hejlocation_network ) );
$hejlocation_check( 0 === $hejlocation_code && $hejlocation_before === $hejlocation_state(), 'nothing is changed' );
$hejlocation_check( str_contains( $hejlocation_out, 'old place tables dropped' ) && str_contains( $hejlocation_out, 'options renamed' ), 'it lists what it would do' );

WP_CLI::log( 'Run' );
[ $hejlocation_code, $hejlocation_out ] = $hejlocation_migrate( 'run' . $hejlocation_network );
$hejlocation_check( 0 === $hejlocation_code && ! str_contains( $hejlocation_out, 'DIFFERENT' ), 'all figures match, exit code 0' );
$hejlocation_check( 1 === preg_match( '/posts with a location\s+3\s+3\s+ok/', $hejlocation_out ) && 1 === preg_match( '/public\s+1\s+1\s+ok/', $hejlocation_out ) && 1 === preg_match( '/private\s+2\s+2\s+ok/', $hejlocation_out ) && 1 === preg_match( '/GPS data\s+1\s+1\s+ok/', $hejlocation_out ), 'located 3, public 1, private 2, GPS 1' );
$hejlocation_check( array( 'lat' => 38.72, 'lng' => -9.14 ) === get_post_meta( $hejlocation_ids[0], '_hejlocation_exact', true ) && '1' === get_post_meta( $hejlocation_ids[0], '_hejlocation_set_by', true ), 'post meta' ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One value.
$hejlocation_check( array() === get_post_meta( $hejlocation_ids[4], '_hejlocation_gps', true ), 'attachment meta' );
$hejlocation_check( '1' === get_user_meta( 1, 'hejlocation_db_notice_dismissed', true ), 'user meta' );
$hejlocation_check( get_option( 'hejlocation_settings' ) === $hejlocation_sets && array( 'rev' => 3 ) === get_option( 'hejlocation_current' ), 'options' );
$hejlocation_check( 'Map' === ( get_option( 'widget_hejlocation_map' )[2]['title'] ?? '' ), 'widget option, the empty placeholder is replaced' );
$hejlocation_check( array( 'text-3', 'hejlocation_map-2' ) === get_option( 'sidebars_widgets' )['sidebar-1'], 'widget areas' );
$hejlocation_check( 'äöü [hejlocation_current]' === get_option( 'widget_text' )[3]['text'] && str_contains( get_option( 'widget_block' )[4]['content'], '"idBase":"hejlocation_map"' ), 'shortcode and widget ID in widgets' );
$hejlocation_check( "ä [hejlocation_map region=\"world\"] [[hejlocation_current]] {$hejlocation_old}_map {{$hejlocation_old}_place} [{$hejlocation_old}_mapping]" === get_post( $hejlocation_ids[0] )->post_content, 'content: shortcodes only' );
$hejlocation_page[0]['settings']['text'] = "ü [hejlocation_map] {{$hejlocation_old}_place}";
$hejlocation_check( get_post_meta( $hejlocation_ids[0], '_bricks_page_content_2', true ) === $hejlocation_page && get_option( 'bricks_hltest' ) === $hejlocation_page, 'Bricks: valid data, dynamic tag, element name and signed code stay' );
$hejlocation_check( str_contains( $hejlocation_out, 'old shortcode in signed code' ), 'signed code is reported' );
$hejlocation_check( false === get_transient( $hejlocation_old . '_stats' ) && null === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', '%' . $wpdb->esc_like( $hejlocation_old ) . '%' ) ), 'transients and tables are gone' );
$hejlocation_like = '%' . $wpdb->esc_like( $hejlocation_old ) . '%';
$hejlocation_left = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ( SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key LIKE %s ) + ( SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s ) + ( SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key LIKE %s )", $hejlocation_like, $hejlocation_like, $hejlocation_like ) );
$hejlocation_check( 0 === $hejlocation_left, 'no old key is left' );

$hejlocation_check( false === get_option( 'hejlocation_version' ), 'the plugin discards what it cached before the migration' );
update_option( 'hejlocation_version', $hejlocation_version );

WP_CLI::log( 'Second run' );
$hejlocation_before                     = $hejlocation_state();
[ $hejlocation_code, $hejlocation_out ] = $hejlocation_migrate( 'run' . $hejlocation_network );
$hejlocation_check( 0 === $hejlocation_code && $hejlocation_before === $hejlocation_state() && str_contains( $hejlocation_out, 'nothing to do' ), 'nothing is changed' );

WP_CLI::log( 'New keys that exist already' );
foreach ( array( 'exact' => 'a:0:{}', 'rev' => '7' ) as $hejlocation_key => $hejlocation_value ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Two values.
	$wpdb->insert(
		$wpdb->postmeta,
		array(
			'post_id'    => $hejlocation_ids[1],
			'meta_key'   => "_{$hejlocation_old}_{$hejlocation_key}",
			'meta_value' => $hejlocation_value,
		)
	);
}
update_option( $hejlocation_old . '_settings', array( 'post_types' => array( 'page' ) ) );
$hejlocation_before                     = $hejlocation_state();
[ $hejlocation_code, $hejlocation_out ] = $hejlocation_migrate( 'run' . $hejlocation_network );
$hejlocation_check( 0 !== $hejlocation_code && $hejlocation_before === $hejlocation_state(), 'nothing is overwritten or mixed, exit code ' . $hejlocation_code );
$hejlocation_check( str_contains( $hejlocation_out, "post {$hejlocation_ids[1]} has a location under the new name" ) && str_contains( $hejlocation_out, 'option hejlocation_settings exists already' ) && str_contains( $hejlocation_out, 'DIFFERENT' ), 'reported: post, settings and the differing figure' );

$hejlocation_clean();

if ( $hejlocation_failed > 0 ) {
	WP_CLI::error( "$hejlocation_failed of $hejlocation_cases checks failed." );
}

WP_CLI::success( "All $hejlocation_cases checks passed." );
