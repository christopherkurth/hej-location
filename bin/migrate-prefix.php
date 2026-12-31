<?php
/**
 * Moves the data of HEJ Location 1.0.3 and older to the names of 1.0.4 (development only).
 *
 * 1.0.4 changed the prefix hej_location_ to hejlocation_ and has no code for
 * the old names. This script renames the stored data of existing sites:
 *
 *   wp eval-file bin/migrate-prefix.php --use-include --skip-plugins=hej-location              dry run, this site
 *   wp eval-file bin/migrate-prefix.php network --use-include --skip-plugins=hej-location      dry run, all sites
 *   wp eval-file bin/migrate-prefix.php run --use-include --skip-plugins=hej-location          writes, this site
 *   wp eval-file bin/migrate-prefix.php run network --use-include --skip-plugins=hej-location  writes, all sites
 *
 * It uses nothing of the plugin, so it runs while the plugin is not loaded
 * (--skip-plugins) or deactivated: right after the files were replaced and
 * before the first normal request, no request ever sees the site without its
 * settings. The order is in README.md, "Update from 1.0.3 or older".
 *
 * A key that already exists under its new name is never overwritten, only
 * reported. At the end, every site gets a comparison of the figures before and
 * after; a difference or a conflict ends with exit code 1. A second run finds
 * nothing to do.
 *
 * This file is not part of the release ZIP (.distignore).
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Build;

use WP_CLI;

defined( 'ABSPATH' ) || exit;

// The whole file works on foreign keys of other tables and on single rows by
// design: $wpdb with names built from $wpdb and the constants below.
// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.SlowDBQuery

/**
 * Renames the stored data from the old to the new prefix.
 */
final class Prefix_Migration {

	/**
	 * Old prefix.
	 *
	 * @var string
	 */
	private const string OLD = 'hej_location';

	/**
	 * New prefix.
	 *
	 * @var string
	 */
	private const string NEW = 'hejlocation';

	/**
	 * First version with the new prefix.
	 *
	 * @var string
	 */
	private const string VERSION = '1.0.4';

	/**
	 * Options that are not renamed but deleted: the plugin builds them again.
	 *
	 * @var string[]
	 */
	private const array REBUILT = array( '_version', '_map_rev' );

	/**
	 * Site options that describe the old place tables, which are dropped.
	 *
	 * @var string[]
	 */
	private const array DATABASE = array( '_db', '_db_schema', '_job_database_import' );

	/**
	 * Old place tables without prefix.
	 *
	 * @var string[]
	 */
	private const array TABLES = array( 'hej_location_places', 'hej_location_place_names' );

	/**
	 * Shortcodes and widget IDs after the prefix.
	 *
	 * @var string
	 */
	private const string TAGS = 'map|current';

	/**
	 * Whether to write.
	 *
	 * @var bool
	 */
	private bool $run;

	/**
	 * What was or would be changed on the current site: label => count.
	 *
	 * @var array<string, int>
	 */
	private array $changes = array();

	/**
	 * Conflicts and problems of the whole run.
	 *
	 * @var int
	 */
	private int $problems = 0;

	/**
	 * Creates the migration.
	 *
	 * @param bool $run Whether to write.
	 */
	public function __construct( bool $run ) {
		$this->run = $run;
	}

	/**
	 * Runs the migration.
	 *
	 * @param bool $network All sites of the network.
	 * @return void
	 */
	public function main( bool $network ): void {
		$this->check_version();

		if ( $network && ! is_multisite() ) {
			WP_CLI::error( 'This is not a network. Leave out "network".' );
		}

		WP_CLI::log( $this->run ? 'Writing.' : 'Dry run: nothing is changed. Add "run" to write.' );

		if ( $network ) {
			$sites = get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			);
			foreach ( $sites as $site ) {
				switch_to_blog( (int) $site );
				$this->site();
				restore_current_blog();
			}
		} else {
			$this->site();
		}

		// Users, site options and the place tables belong to the whole network.
		if ( $network || ! is_multisite() ) {
			$this->network();
		} else {
			WP_CLI::log( '' );
			WP_CLI::log( 'Skipped, because they belong to the whole network: user meta, site options, site transients, place tables. Use "network".' );
		}

		if ( $this->run ) {
			wp_cache_flush();
		}

		WP_CLI::log( '' );
		if ( $this->problems > 0 ) {
			WP_CLI::error( sprintf( '%d conflict(s) or difference(s), see above.', $this->problems ) );
		}
		WP_CLI::success( $this->run ? 'Migration finished, all figures match. Now reload the place database.' : 'Dry run finished without conflicts.' );
	}

	/**
	 * Stops unless the installed files are 1.0.4 or later.
	 *
	 * The version of the files, not of the running plugin: the script is meant
	 * to run while the plugin is not loaded.
	 *
	 * @return void
	 */
	private function check_version(): void {
		$file    = WP_PLUGIN_DIR . '/hej-location/hej-location.php';
		$data    = is_readable( $file ) ? get_file_data( $file, array( 'version' => 'Version' ) ) : array();
		$version = $data['version'] ?? '';

		if ( '' === $version || version_compare( $version, self::VERSION, '<' ) ) {
			WP_CLI::error( sprintf( 'The installed files of HEJ Location are version %s. Replace them with %s or later first.', '' === $version ? 'unknown' : $version, self::VERSION ) );
		}

		if ( defined( 'HEJ_LOCATION_VERSION' ) ) {
			WP_CLI::error( 'An old version of HEJ Location is loaded in this request.' );
		}
	}

	/**
	 * Migrates the current site and compares its figures.
	 *
	 * @return void
	 */
	private function site(): void {
		$this->changes = array();

		WP_CLI::log( '' );
		WP_CLI::log( sprintf( 'Site %d: %s', get_current_blog_id(), home_url( '/' ) ) );

		$before = $this->figures( array( self::OLD, self::NEW ) );

		$this->post_meta();
		$this->options();
		$this->sidebars();
		$this->content();
		$this->builder();
		$this->stored_options();
		$this->transients();
		$this->report_code();

		if ( $this->run && array() !== $this->changes ) {
			// A request between update and migration has cached maps and figures
			// without any location. Without its version option the plugin
			// discards them on the next request, as after an update.
			delete_option( self::NEW . '_version' );
		}

		if ( $this->run ) {
			// Rows were changed behind the back of the meta and options APIs.
			wp_cache_flush();
		}

		$this->print_changes();
		$this->compare( $before );
	}

	/**
	 * Parts of the network: users, site options and tables.
	 *
	 * @return void
	 */
	private function network(): void {
		global $wpdb;

		$this->changes = array();

		WP_CLI::log( '' );
		WP_CLI::log( is_multisite() ? 'Network' : 'Users and place database' );

		$this->user_meta();

		// On a single site they are rows of the options table and done already,
		// except those of the place database.
		if ( is_multisite() ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_id, site_id, meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", $wpdb->esc_like( self::OLD ) . '%' ) );
			foreach ( $rows as $row ) {
				$suffix = substr( (string) $row->meta_key, strlen( self::OLD ) );

				if ( in_array( $suffix, self::DATABASE, true ) ) {
					$this->count( 'site options of the old place database deleted' );
					if ( $this->run ) {
						$wpdb->delete( $wpdb->sitemeta, array( 'meta_id' => $row->meta_id ) );
					}
					continue;
				}

				$exists = $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->sitemeta} WHERE site_id = %d AND meta_key = %s", $row->site_id, self::NEW . $suffix ) );
				if ( null !== $exists ) {
					$this->conflict( sprintf( 'site option %s exists already', self::NEW . $suffix ) );
					continue;
				}
				$this->count( 'site options renamed' );
				if ( $this->run ) {
					$wpdb->update( $wpdb->sitemeta, array( 'meta_key' => self::NEW . $suffix ), array( 'meta_id' => $row->meta_id ) );
				}
			}

			foreach ( array( '_site_transient_', '_site_transient_timeout_' ) as $start ) {
				$this->delete_like( $wpdb->sitemeta, 'meta_key', $start );
			}
		}

		foreach ( self::TABLES as $base ) {
			foreach ( array( '', '_new', '_old' ) as $suffix ) {
				$table = $wpdb->base_prefix . $base . $suffix;
				if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
					continue;
				}
				$this->count( 'old place tables dropped' );
				if ( $this->run ) {
					$wpdb->query( "DROP TABLE `{$table}`" );
				}
			}
		}

		$this->print_changes();
	}

	/**
	 * Post and attachment meta.
	 *
	 * A post that has a location under the new name already is left alone as a
	 * whole: single old values in it would mix two states.
	 *
	 * @return void
	 */
	private function post_meta(): void {
		global $wpdb;

		$old  = $wpdb->esc_like( '_' . self::OLD . '_' ) . '%';
		$skip = array_map(
			'intval',
			$wpdb->get_col(
				$wpdb->prepare(
					"SELECT DISTINCT o.post_id FROM {$wpdb->postmeta} AS o INNER JOIN {$wpdb->postmeta} AS n ON n.post_id = o.post_id AND n.meta_key = %s WHERE o.meta_key LIKE %s",
					'_' . self::NEW . '_exact',
					$old
				)
			)
		);
		foreach ( $skip as $post_id ) {
			$this->conflict( sprintf( 'post %d has a location under the new name already, its old fields stay', $post_id ) );
		}
		$not_in = array() === $skip ? '' : ' AND post_id NOT IN ( ' . implode( ', ', $skip ) . ' )';

		foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE %s{$not_in}", $old ) ) as $key ) {
			$key   = (string) $key;
			$new   = '_' . self::NEW . substr( $key, strlen( '_' . self::OLD ) );
			$both  = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT o.post_id FROM {$wpdb->postmeta} AS o INNER JOIN {$wpdb->postmeta} AS n ON n.post_id = o.post_id AND n.meta_key = %s WHERE o.meta_key = %s", $new, $key ) ) );
			$both  = array_diff( $both, $skip );
			$where = $not_in . ( array() === $both ? '' : ' AND post_id NOT IN ( ' . implode( ', ', $both ) . ' )' );

			foreach ( $both as $post_id ) {
				$this->conflict( sprintf( 'post %d has %s already', $post_id, $new ) );
			}

			$this->count( 'post meta rows renamed', (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s{$where}", $key ) ) );
			if ( $this->run ) {
				$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->postmeta} SET meta_key = %s WHERE meta_key = %s{$where}", $new, $key ) );
			}
		}
	}

	/**
	 * User meta: own keys, and the widget ID in the box order of the dashboard.
	 *
	 * @return void
	 */
	private function user_meta(): void {
		global $wpdb;

		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT umeta_id, user_id, meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $wpdb->esc_like( self::OLD . '_' ) . '%' ) ) as $row ) {
			$new = self::NEW . substr( (string) $row->meta_key, strlen( self::OLD ) );

			if ( null !== $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key = %s", $row->user_id, $new ) ) ) {
				$this->conflict( sprintf( 'user %d has %s already', $row->user_id, $new ) );
				continue;
			}
			$this->count( 'user meta rows renamed' );
			if ( $this->run ) {
				$wpdb->update( $wpdb->usermeta, array( 'meta_key' => $new ), array( 'umeta_id' => $row->umeta_id ) );
			}
		}

		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT umeta_id, meta_key, meta_value FROM {$wpdb->usermeta} WHERE ( meta_key LIKE %s OR meta_key LIKE %s OR meta_key LIKE %s ) AND meta_value LIKE %s", '%meta-box-order\_%', '%closedpostboxes\_%', '%metaboxhidden\_%', '%' . $wpdb->esc_like( self::OLD . '_current' ) . '%' ) );
		foreach ( $rows as $row ) {
			$value = $this->convert( (string) $row->meta_value, 'user meta ' . $row->meta_key, static fn( string $text ): string => (string) preg_replace( '/(?<![\w-])' . self::OLD . '_current(?![\w-])/', self::NEW . '_current', $text ) );
			if ( null === $value ) {
				continue;
			}
			$this->count( 'dashboard layouts of users updated' );
			if ( $this->run ) {
				$wpdb->update( $wpdb->usermeta, array( 'meta_value' => $value ), array( 'umeta_id' => $row->umeta_id ) );
			}
		}
	}

	/**
	 * Own options and widget options.
	 *
	 * @return void
	 */
	private function options(): void {
		global $wpdb;

		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( self::OLD . '_' ) . '%', $wpdb->esc_like( 'widget_' . self::OLD . '_' ) . '%' ) );

		foreach ( $names as $name ) {
			$name   = (string) $name;
			$widget = str_starts_with( $name, 'widget_' );
			$suffix = substr( $name, strlen( ( $widget ? 'widget_' : '' ) . self::OLD ) );
			$new    = ( $widget ? 'widget_' : '' ) . self::NEW . $suffix;

			if ( ! $widget && in_array( $suffix, array_merge( self::REBUILT, self::DATABASE ), true ) ) {
				$this->count( 'options deleted that the plugin builds again' );
				if ( $this->run ) {
					$wpdb->delete( $wpdb->options, array( 'option_name' => $name ) );
				}
				continue;
			}

			$existing = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $new ) );
			if ( null !== $existing ) {
				// WordPress stores an empty option for every registered widget on
				// the first request with the new version: no data, only a placeholder.
				$placeholder = $widget && is_array( maybe_unserialize( $existing ) ) && array() === array_diff_key( maybe_unserialize( $existing ), array( '_multiwidget' => 1 ) );

				if ( ! $placeholder ) {
					$this->conflict( sprintf( 'option %s exists already', $new ) );
					continue;
				}
				if ( $this->run ) {
					$wpdb->delete( $wpdb->options, array( 'option_name' => $new ) );
				}
			}

			$this->count( $widget ? 'widget options renamed' : 'options renamed' );
			if ( $this->run ) {
				$wpdb->update( $wpdb->options, array( 'option_name' => $new ), array( 'option_name' => $name ) );
			}
		}
	}

	/**
	 * Widget IDs in the sidebars, also in the copies of the themes.
	 *
	 * @return void
	 */
	private function sidebars(): void {
		global $wpdb;

		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE ( option_name = 'sidebars_widgets' OR option_name LIKE %s ) AND option_value LIKE %s", $wpdb->esc_like( 'theme_mods_' ) . '%', '%' . $wpdb->esc_like( self::OLD . '_' ) . '%' ) );

		foreach ( $rows as $row ) {
			$value = $this->convert( (string) $row->option_value, 'option ' . $row->option_name, static fn( string $text ): string => (string) preg_replace( '/^' . self::OLD . '_(' . self::TAGS . ')-(\d+)$/', self::NEW . '_$1-$2', $text ) );
			$this->store_option( (string) $row->option_name, $value, 'widget areas updated' );
		}
	}

	/**
	 * Shortcodes and legacy widget blocks in the content of all posts.
	 *
	 * Revisions too: one that is restored later must work. The modified date
	 * stays, nothing a reader sees has changed.
	 *
	 * @return void
	 */
	private function content(): void {
		global $wpdb;

		$like = '%' . $wpdb->esc_like( self::OLD . '_' ) . '%';
		$ids  = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_content LIKE %s OR post_excerpt LIKE %s OR post_content_filtered LIKE %s", $like, $like, $like ) );

		foreach ( $ids as $id ) {
			$row     = (array) $wpdb->get_row( $wpdb->prepare( "SELECT post_content, post_excerpt, post_content_filtered FROM {$wpdb->posts} WHERE ID = %d", $id ) );
			$changed = array();

			foreach ( $row as $field => $text ) {
				$new = $this->replace_text( (string) $text );
				if ( $new !== $text ) {
					$changed[ $field ] = $new;
				}
			}
			if ( array() === $changed ) {
				continue;
			}
			$this->count( 'posts with shortcodes updated' );
			if ( $this->run ) {
				$wpdb->update( $wpdb->posts, $changed, array( 'ID' => $id ) );
			}
		}
	}

	/**
	 * Shortcodes in the page data of Bricks.
	 *
	 * Written directly: Bricks filters update_metadata() for its own keys.
	 *
	 * @return void
	 */
	private function builder(): void {
		global $wpdb;

		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_id, post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE meta_key LIKE %s AND meta_value LIKE %s", $wpdb->esc_like( '_bricks_' ) . '%', '%' . $wpdb->esc_like( self::OLD . '_' ) . '%' ) );

		foreach ( $rows as $row ) {
			$value = $this->convert( (string) $row->meta_value, sprintf( 'post %d, %s', $row->post_id, $row->meta_key ), array( $this, 'replace_text' ) );
			if ( null === $value ) {
				continue;
			}
			$this->count( 'Bricks page data updated' );
			if ( $this->run ) {
				$wpdb->update( $wpdb->postmeta, array( 'meta_value' => $value ), array( 'meta_id' => $row->meta_id ) );
			}
		}
	}

	/**
	 * Shortcodes in widgets and in the options of Bricks.
	 *
	 * @return void
	 */
	private function stored_options(): void {
		global $wpdb;

		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE ( option_name LIKE %s OR option_name LIKE %s ) AND option_value LIKE %s", $wpdb->esc_like( 'widget_' ) . '%', $wpdb->esc_like( 'bricks_' ) . '%', '%' . $wpdb->esc_like( self::OLD . '_' ) . '%' ) );

		foreach ( $rows as $row ) {
			$value = $this->convert( (string) $row->option_value, 'option ' . $row->option_name, array( $this, 'replace_text' ) );
			$this->store_option( (string) $row->option_name, $value, str_starts_with( (string) $row->option_name, 'widget_' ) ? 'widgets with shortcodes updated' : 'Bricks options updated' );
		}
	}

	/**
	 * Old transients of the current site.
	 *
	 * @return void
	 */
	private function transients(): void {
		global $wpdb;

		foreach ( array( '_transient_', '_transient_timeout_', '_site_transient_', '_site_transient_timeout_' ) as $start ) {
			$this->delete_like( $wpdb->options, 'option_name', $start );
		}
	}

	/**
	 * Names old code that the script does not change: hooks, functions, classes.
	 *
	 * Bricks signs code, so a changed code element would no longer run.
	 *
	 * @return void
	 */
	private function report_code(): void {
		global $wpdb;

		$pattern = '/(?<![\w{])' . self::OLD . '_\w+\s*\(|[\'"]' . self::OLD . '_\w+[\'"]|HejChris\\\\+Location\\\\|HEJ_LOCATION_\w+/';
		$like    = '%' . $wpdb->esc_like( self::OLD . '_' ) . '%';

		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_content FROM {$wpdb->posts} WHERE post_type <> 'revision' AND post_content LIKE %s", $like ) ) as $row ) {
			if ( 1 === preg_match( $pattern, (string) preg_replace( '/"idBase":"' . self::OLD . '_\w+"/', '', (string) $row->post_content ), $found ) ) {
				WP_CLI::warning( sprintf( 'post %d contains "%s": please check it yourself.', $row->ID, $found[0] ) );
			}
		}
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE meta_key LIKE %s AND meta_value LIKE %s", $wpdb->esc_like( '_bricks_' ) . '%', $like ) ) as $row ) {
			if ( 1 === preg_match( $pattern, (string) $row->meta_value, $found ) ) {
				WP_CLI::warning( sprintf( 'post %d, %s contains "%s": please check it yourself.', $row->post_id, $row->meta_key, $found[0] ) );
			}
		}
	}

	/**
	 * Replaces shortcodes and the widget ID of legacy widget blocks in a text.
	 *
	 * Only a shortcode tag right after its bracket: dynamic tags of Bricks
	 * ({hej_location_…}) keep their names.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public function replace_text( string $text ): string {
		return (string) preg_replace(
			array(
				'/\[(\/?)' . self::OLD . '_(' . self::TAGS . ')(?![\w-])/',
				'/("idBase":\s*")' . self::OLD . '_(' . self::TAGS . ')"/',
			),
			array( '[$1' . self::NEW . '_$2', '$1' . self::NEW . '_$2"' ),
			$text
		);
	}

	/**
	 * Applies a replacement to a stored value, inside serialized data too.
	 *
	 * Serialized data is unpacked, walked and packed again, so the lengths of
	 * the strings stay right. Objects are never created; data that holds some
	 * is left alone and reported.
	 *
	 * @param string                   $raw     Stored value.
	 * @param string                   $where   Where it is stored, for messages.
	 * @param callable(string): string $replace Replacement for one string.
	 * @return string|null Null if nothing changes.
	 */
	private function convert( string $raw, string $where, callable $replace ): ?string {
		if ( ! is_serialized( $raw ) ) {
			$new = $replace( $raw );
			return $new === $raw ? null : $new;
		}

		$data   = @unserialize( $raw, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- Damaged data gives false, which is reported; no objects are created.
		$object = false;

		$walk = static function ( mixed $value ) use ( &$walk, &$object, $replace, $where ): mixed {
			// Bricks signs code: changed here, it would no longer run at all.
			if ( is_array( $value ) && isset( $value['signature'] ) ) {
				if ( array_map( $walk, array_diff_key( $value, array( 'signature' => 1 ) ) ) !== array_diff_key( $value, array( 'signature' => 1 ) ) ) {
					WP_CLI::warning( $where . ' has an old shortcode in signed code: please change and sign it in Bricks.' );
				}
				return $value;
			}
			if ( is_string( $value ) ) {
				return $replace( $value );
			}
			if ( is_object( $value ) ) {
				$object = true;
			}
			return is_array( $value ) ? array_map( $walk, $value ) : $value;
		};

		$new = $walk( $data );

		// An object next to nothing but dynamic tags or CSS classes is no problem.
		if ( $object && $replace( $raw ) === $raw && $new === $data ) {
			return null;
		}

		if ( $object || ( false === $data && 'b:0;' !== $raw ) ) {
			$this->conflict( $where . ( $object ? ' holds an object' : ' is damaged' ) . ' and was left alone' );
			return null;
		}

		if ( $new === $data ) {
			return null;
		}

		return serialize( $new ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- The format WordPress stores.
	}

	/**
	 * Stores an option value read from the table.
	 *
	 * @param string      $name  Option.
	 * @param string|null $value Value; null: nothing to change.
	 * @param string      $label Label of the count.
	 * @return void
	 */
	private function store_option( string $name, ?string $value, string $label ): void {
		global $wpdb;

		if ( null === $value ) {
			return;
		}
		$this->count( $label );
		if ( $this->run ) {
			$wpdb->update( $wpdb->options, array( 'option_value' => $value ), array( 'option_name' => $name ) );
		}
	}

	/**
	 * Deletes old transients by the start of their name.
	 *
	 * @param string $table  Table.
	 * @param string $column Name column.
	 * @param string $start  Text before the prefix.
	 * @return void
	 */
	private function delete_like( string $table, string $column, string $start ): void {
		global $wpdb;

		$like = $wpdb->esc_like( $start . self::OLD . '_' ) . '%';
		$this->count( 'old transients deleted', (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE {$column} LIKE %s", $like ) ) );
		if ( $this->run ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE {$column} LIKE %s", $like ) );
		}
	}

	/**
	 * Figures of the current site, read from the tables.
	 *
	 * "Before" counts a post once, whether its location has the old or the new
	 * name, so a second run and a site with conflicts are compared correctly;
	 * "after" counts new names only.
	 *
	 * @param string[] $prefixes Prefixes to count.
	 * @return array<string, string|int>
	 */
	private function figures( array $prefixes ): array {
		global $wpdb;

		$exact = implode( ', ', array_map( static fn( string $prefix ): string => "'_{$prefix}_exact'", $prefixes ) );
		$gps   = implode( ', ', array_map( static fn( string $prefix ): string => "'_{$prefix}_gps'", $prefixes ) );

		// Public: a geo_public of 1 and no other value (Location\Visibility).
		$row = (array) $wpdb->get_row(
			"SELECT COUNT(*) AS located, COALESCE( SUM( is_public ), 0 ) AS open FROM (
				SELECT m.post_id, IF( COUNT( CASE WHEN g.meta_value = '1' THEN 1 END ) > 0 AND COUNT( CASE WHEN g.meta_value <> '1' THEN 1 END ) = 0, 1, 0 ) AS is_public
				FROM ( SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ( {$exact} ) ) AS m
				LEFT JOIN {$wpdb->postmeta} AS g ON g.post_id = m.post_id AND g.meta_key = 'geo_public'
				GROUP BY m.post_id
			) AS posts"
		);

		$settings = '';
		foreach ( $prefixes as $prefix ) {
			$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $prefix . '_settings' ) );
			if ( null !== $value ) {
				$settings = $value;
				break;
			}
		}
		$stored = maybe_unserialize( $settings );
		$types  = is_array( $stored ) && isset( $stored['post_types'] ) && is_array( $stored['post_types'] ) ? $stored['post_types'] : array();

		return array(
			'posts with a location'     => (int) ( $row['located'] ?? 0 ),
			'public'                    => (int) ( $row['open'] ?? 0 ),
			'private'                   => (int) ( $row['located'] ?? 0 ) - (int) ( $row['open'] ?? 0 ),
			'attachments with GPS data' => (int) $wpdb->get_var( "SELECT COUNT( DISTINCT post_id ) FROM {$wpdb->postmeta} WHERE meta_key IN ( {$gps} )" ),
			'settings found'            => '' === $settings ? 'no' : 'yes (' . substr( md5( $settings ), 0, 8 ) . ')',
			'enabled post types'        => array() === $types ? '-' : implode( ', ', array_map( 'strval', $types ) ),
		);
	}

	/**
	 * Prints the figures before and after; differences are errors.
	 *
	 * @param array<string, string|int> $before Figures before.
	 * @return void
	 */
	private function compare( array $before ): void {
		$after = $this->figures( array( self::NEW ) );
		$items = array();

		foreach ( $before as $label => $value ) {
			$same = $value === $after[ $label ];
			if ( $this->run && ! $same ) {
				++$this->problems;
			}
			$items[] = array(
				'figure' => $label,
				'before' => (string) $value,
				'after'  => $this->run ? (string) $after[ $label ] : '(dry run)',
				'result' => $this->run ? ( $same ? 'ok' : 'DIFFERENT' ) : '-',
			);
		}

		WP_CLI\Utils\format_items( 'table', $items, array( 'figure', 'before', 'after', 'result' ) );
	}

	/**
	 * Counts a change.
	 *
	 * @param string $label  Label.
	 * @param int    $number Number.
	 * @return void
	 */
	private function count( string $label, int $number = 1 ): void {
		if ( $number > 0 ) {
			$this->changes[ $label ] = ( $this->changes[ $label ] ?? 0 ) + $number;
		}
	}

	/**
	 * Reports something the script leaves alone.
	 *
	 * @param string $message Message.
	 * @return void
	 */
	private function conflict( string $message ): void {
		++$this->problems;
		WP_CLI::warning( $message . '.' );
	}

	/**
	 * Prints what was or would be changed.
	 *
	 * @return void
	 */
	private function print_changes(): void {
		if ( array() === $this->changes ) {
			WP_CLI::log( '  nothing to do' );
			return;
		}
		foreach ( $this->changes as $label => $number ) {
			WP_CLI::log( sprintf( '  %6d  %s', $number, $label ) );
		}
	}
}

/**
 * Positional arguments of "wp eval-file".
 *
 * @var string[] $args
 */
$hejlocation_args    = isset( $args ) && is_array( $args ) ? $args : array();
$hejlocation_unknown = array_diff( $hejlocation_args, array( 'run', 'network' ) );

if ( array() !== $hejlocation_unknown ) {
	WP_CLI::error( 'Unknown argument: ' . implode( ', ', $hejlocation_unknown ) . '. Allowed: run, network.' );
}

( new Prefix_Migration( in_array( 'run', $hejlocation_args, true ) ) )->main( in_array( 'network', $hejlocation_args, true ) );
