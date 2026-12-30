<?php
/**
 * Settings page section: place database.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Admin;

use HejChris\HejLocation\Database\Access;
use HejChris\HejLocation\Database\Engine;
use HejChris\HejLocation\Database\Import_Job;
use HejChris\HejLocation\Database\Overview;
use HejChris\HejLocation\Database\Schema;
use HejChris\HejLocation\Database\Status;
use HejChris\HejLocation\Database\Upgrader;

defined( 'ABSPATH' ) || exit;

/**
 * Shows the state of the place database and runs import and
 * recalculation through the REST endpoints (assets/js/database.js).
 *
 * Nothing here is a setting: the tab has no form and no save button.
 */
final class Database_Section {

	/**
	 * Script handle.
	 *
	 * @var string
	 */
	public const string SCRIPT = 'hejlocation-database';

	/**
	 * Anchor of the section on the settings page.
	 *
	 * @var string
	 */
	public const string ANCHOR = 'hej-location-database';

	/**
	 * Enqueues the script on the settings page.
	 *
	 * @param string $hook_suffix Hook suffix of the page.
	 * @return void
	 */
	public function enqueue( string $hook_suffix ): void {
		if ( 'settings_page_hej-location' !== $hook_suffix || ! Engine::is_supported() ) {
			return;
		}

		$overview = Overview::get();

		wp_enqueue_script(
			self::SCRIPT,
			HEJLOCATION_URL . 'assets/js/database.js',
			array( 'wp-api-fetch', 'wp-i18n' ),
			HEJLOCATION_VERSION,
			array( 'in_footer' => true )
		);
		wp_set_script_translations( self::SCRIPT, 'hej-location', HEJLOCATION_PATH . 'languages' );
		wp_add_inline_script( self::SCRIPT, 'window.hejlocationDatabase = ' . wp_json_encode( $overview + array( 'display' => self::display( $overview ) ) ) . ';', 'before' );
	}

	/**
	 * Renders the tab.
	 *
	 * Every state has its own area; assets/js/database.js shows the one that
	 * applies, also right after the page loads (interrupted or failed import).
	 *
	 * Without the capability to change the shared database (Access) only its
	 * state is shown, without any control or call to update. Recalculating
	 * the names stays: it only changes posts of this site.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! Engine::is_supported() ) {
			$this->render_unsupported();
			return;
		}

		Upgrader::maybe_upgrade();

		$can_manage = Access::can_manage();

		$overview = Overview::get();
		$display  = self::display( $overview );
		$is_full  = Status::BASE !== $overview['dataset'];
		$rows     = array(
			'dataset'   => __( 'Dataset', 'hej-location' ),
			'data_date' => __( 'GeoNames data date', 'hej-location' ),
			'places'    => __( 'Places', 'hej-location' ),
			'size'      => __( 'Size in the database', 'hej-location' ),
			'imported'  => __( 'Last update', 'hej-location' ),
		);
		?>
		<div id="<?php echo esc_attr( self::ANCHOR ); ?>" class="hej-location-database">
			<p><?php esc_html_e( 'Place names are looked up in a local place database. Searching and finding places never sends a request to another server.', 'hej-location' ); ?></p>

			<?php Database_Retry::render(); ?>

			<table class="widefat striped hej-location-db-status">
				<caption class="screen-reader-text"><?php esc_html_e( 'State of the place database', 'hej-location' ); ?></caption>
				<tbody>
					<?php foreach ( $rows as $field => $label ) : ?>
						<tr>
							<th scope="row"><?php echo esc_html( $label ); ?></th>
							<td data-hej-field="<?php echo esc_attr( $field ); ?>"><?php echo esc_html( $display[ $field ] ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<?php if ( is_multisite() ) : ?>
				<p class="description">
					<?php esc_html_e( 'The place database is shared: the data applies to all sites of this network.', 'hej-location' ); ?>
					<?php if ( ! $can_manage ) : ?>
						<?php esc_html_e( 'It is managed by the network administrator; only they can load, update or reset it.', 'hej-location' ); ?>
					<?php endif; ?>
				</p>
			<?php endif; ?>

			<?php if ( $can_manage && Status::UNKNOWN === $overview['dataset'] ) : ?>
				<div class="notice notice-warning inline"><p><?php esc_html_e( 'Data status unknown – please update the place database.', 'hej-location' ); ?></p></div>
			<?php endif; ?>

			<?php if ( $can_manage && $overview['new_names'] ) : ?>
				<div class="notice notice-info inline"><p><?php esc_html_e( 'New place names available – update the place database.', 'hej-location' ); ?></p></div>
			<?php endif; ?>

			<?php
			// Without tables there is nothing to load into; the retry comes first.
			if ( $can_manage && Schema::is_ready() ) {
				$this->render_controls( $is_full );
			}
			?>

			<div class="hej-location-db-box" data-hej-area="names">
				<h2><?php esc_html_e( 'Recalculate place names', 'hej-location' ); ?></h2>
				<p><?php esc_html_e( 'After an update of the place database, the automatic place names of this site can be built again from the new data. Names you typed yourself stay unchanged.', 'hej-location' ); ?></p>
				<p class="hej-location-db-box__hint" data-hej-show="names_suggested" <?php echo $overview['names_suggested'] ? '' : 'hidden'; ?>>
					<?php esc_html_e( 'Recommended: the place database was updated since the names were last calculated.', 'hej-location' ); ?>
				</p>
				<div class="hej-location-progress" data-hej-area="names-progress" hidden>
					<progress max="100" value="0" aria-labelledby="hej-location-names-message"></progress>
				</div>
				<p id="hej-location-names-message" aria-live="polite" data-hej-text="names"></p>
				<p>
					<button type="button" class="button" data-hej-action="names"><?php esc_html_e( 'Recalculate place names', 'hej-location' ); ?></button>
					<button type="button" class="button" data-hej-action="names-cancel" hidden><?php esc_html_e( 'Cancel', 'hej-location' ); ?></button>
				</p>
			</div>

			<p class="description">
				<?php
				printf(
					/* translators: %s: link to geonames.org */
					esc_html__( 'Place data: %s, CC BY 4.0', 'hej-location' ),
					'<a href="https://www.geonames.org/" target="_blank" rel="noopener noreferrer">GeoNames (geonames.org)</a>'
				);
				?>
				<br>
				<?php
				printf(
					/* translators: %s: link to naturalearthdata.com */
					esc_html__( 'Map data: %s, public domain', 'hej-location' ),
					'<a href="https://www.naturalearthdata.com/" target="_blank" rel="noopener noreferrer">Natural Earth (naturalearthdata.com)</a>'
				);
				?>
			</p>
			<?php if ( $can_manage ) : ?>
				<noscript><p><?php esc_html_e( 'Loading the place database needs JavaScript. You can also use WP-CLI: wp hej-location db import', 'hej-location' ); ?></p></noscript>

				<p class="hej-location-db-reset" data-hej-show="reset" <?php echo $is_full ? '' : 'hidden'; ?>>
					<button type="button" class="button-link button-link-delete" data-hej-action="reset"><?php esc_html_e( 'Reset to base data', 'hej-location' ); ?></button>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Notice, progress and update box: only for users who may change the database.
	 *
	 * @param bool $is_full Whether the full version is loaded.
	 * @return void
	 */
	private function render_controls( bool $is_full ): void {
		$set   = Import_Job::DATASETS['cities500'];
		$small = Import_Job::DATASETS['cities1000'];

		// Result of the last action: success, cancelled or error.
		?>
		<div class="notice inline hej-location-db-notice" data-hej-area="notice" hidden>
			<p data-hej-text="notice" aria-live="polite"></p>
			<p data-hej-show="fallback" hidden>
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: approximate number of places, 2: approximate download size in MB, 3: approximate space in the database in MB */
						__( 'The smaller version (GeoNames "cities1000", places with 1,000 or more inhabitants) has about %1$s places, a download of about %2$s MB, and needs about %3$s MB in the database.', 'hej-location' ),
						number_format_i18n( $small['approx_places'] ),
						number_format_i18n( $small['approx_mb'] ),
						number_format_i18n( $small['approx_db_mb'] )
					)
				);
				?>
			</p>
			<p data-hej-show="fallback" hidden>
				<button type="button" class="button" data-hej-action="start" data-hej-dataset="cities1000"><?php esc_html_e( 'Load the smaller version', 'hej-location' ); ?></button>
			</p>
		</div>

		<?php // Running or interrupted import. ?>
		<div class="hej-location-progress" data-hej-area="progress" hidden>
			<progress max="100" value="0" aria-labelledby="hej-location-db-message"></progress>
			<p id="hej-location-db-message" aria-live="polite"></p>
			<p>
				<button type="button" class="button button-primary" data-hej-action="resume" hidden><?php esc_html_e( 'Resume', 'hej-location' ); ?></button>
				<button type="button" class="button" data-hej-action="cancel"><?php esc_html_e( 'Cancel', 'hej-location' ); ?></button>
			</p>
		</div>

		<?php // Idle: closed once the full version is loaded, open with base data only. ?>
		<details class="hej-location-db-update" data-hej-area="update" <?php echo $is_full ? '' : 'open'; ?>>
			<summary><?php esc_html_e( 'Update the place database', 'hej-location' ); ?></summary>
			<p>
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: approximate number of places, 2: approximate download size in MB, 3: approximate space in the database in MB */
						__( 'Only countries, regions and capitals are included with the plugin. The full version adds about %1$s places with 500 or more inhabitants (GeoNames "cities500"). It is a download of about %2$s MB from download.geonames.org and needs about %3$s MB in the database.', 'hej-location' ),
						number_format_i18n( $set['approx_places'] ),
						number_format_i18n( $set['approx_mb'] ),
						number_format_i18n( $set['approx_db_mb'] )
					)
				);
				?>
			</p>
			<p>
				<?php esc_html_e( 'Only this one request goes to GeoNames, without any data about you or your site besides the usual connection data (IP address). The data is licensed under CC BY 4.0. After the import, everything works locally.', 'hej-location' ); ?>
			</p>
			<p>
				<label for="hej-location-db-consent">
					<input type="checkbox" id="hej-location-db-consent">
					<?php esc_html_e( 'I agree that the place data is downloaded from GeoNames.', 'hej-location' ); ?>
				</label>
			</p>
			<p>
				<button type="button" class="button button-primary" data-hej-action="start" data-hej-dataset="cities500" disabled>
					<?php echo esc_html( $is_full ? __( 'Update', 'hej-location' ) : __( 'Load full place database', 'hej-location' ) ); ?>
				</button>
			</p>
		</details>
		<?php
	}

	/**
	 * The tab without the place database (SQLite): the reason and what still works.
	 *
	 * No status table and no buttons: they would read tables that do not exist.
	 *
	 * @return void
	 */
	private function render_unsupported(): void {
		?>
		<div id="<?php echo esc_attr( self::ANCHOR ); ?>" class="hej-location-database">
			<div class="notice notice-warning inline">
				<p><strong><?php echo esc_html( Engine::notice() ); ?></strong></p>
				<p><?php esc_html_e( 'Until then, places are not found by name: enter locations as coordinates or use your device location. Maps, the current location and everything else work.', 'hej-location' ); ?></p>
			</div>
			<p class="description">
				<?php
				printf(
					/* translators: %s: link to naturalearthdata.com */
					esc_html__( 'Map data: %s, public domain', 'hej-location' ),
					'<a href="https://www.naturalearthdata.com/" target="_blank" rel="noopener noreferrer">Natural Earth (naturalearthdata.com)</a>'
				);
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * The overview as text, for the table and for updating it after an import.
	 *
	 * @param array<string, mixed> $overview Overview::get().
	 * @return array{dataset: string, data_date: string, places: string, size: string, imported: string, is_full: bool}
	 */
	public static function display( array $overview ): array {
		return array(
			'dataset'   => self::dataset_label( (string) $overview['dataset'] ),
			'data_date' => self::date( (string) $overview['data_date'] ),
			'places'    => number_format_i18n( (int) $overview['places'] ),
			'size'      => self::size( $overview['size_mb'] ),
			'imported'  => self::imported( $overview ),
			'is_full'   => Status::BASE !== $overview['dataset'],
		);
	}

	/**
	 * Translated name of a dataset.
	 *
	 * @param string $dataset Dataset.
	 * @return string
	 */
	public static function dataset_label( string $dataset ): string {
		return match ( $dataset ) {
			'cities500'  => __( 'Full version (places with 500+ inhabitants)', 'hej-location' ),
			'cities1000' => __( 'Full version (places with 1,000+ inhabitants)', 'hej-location' ),
			'unknown'    => __( 'Unknown', 'hej-location' ),
			default      => __( 'Base data (countries, regions, capitals)', 'hej-location' ),
		};
	}

	/**
	 * Table size, e.g. "94.3 MB (places 58.2 MB, names 36.1 MB)".
	 *
	 * @param mixed $size Schema::size() result.
	 * @return string
	 */
	private static function size( mixed $size ): string {
		if ( ! is_array( $size ) ) {
			return '–';
		}

		return sprintf(
			/* translators: 1: total size, 2: size of the places table, 3: size of the names table, all in MB */
			__( '%1$s MB (places %2$s MB, names %3$s MB)', 'hej-location' ),
			number_format_i18n( (float) ( $size['total'] ?? 0 ), 1 ),
			number_format_i18n( (float) ( $size['places'] ?? 0 ), 1 ),
			number_format_i18n( (float) ( $size['names'] ?? 0 ), 1 )
		);
	}

	/**
	 * Date in the site format.
	 *
	 * @param string $date Y-m-d.
	 * @return string
	 */
	private static function date( string $date ): string {
		$time = '' === $date ? false : strtotime( $date . ' 12:00:00 UTC' );

		return false === $time ? '–' : (string) wp_date( (string) get_option( 'date_format' ), $time );
	}

	/**
	 * "21 December 2026, 18:21 · via WP-CLI" in the site's time zone.
	 *
	 * @param array<string, mixed> $overview Overview.
	 * @return string
	 */
	private static function imported( array $overview ): string {
		$time = (int) $overview['imported_at'];

		if ( $time <= 0 ) {
			return '–';
		}

		$when = sprintf(
			/* translators: 1: date, 2: time */
			__( '%1$s, %2$s', 'hej-location' ),
			wp_date( (string) get_option( 'date_format' ), $time ),
			wp_date( (string) get_option( 'time_format' ), $time )
		);
		$by   = is_array( $overview['imported_by'] ) ? $overview['imported_by'] : array();
		$via  = (string) ( $by['via'] ?? '' );
		$user = get_userdata( (int) ( $by['user_id'] ?? 0 ) );

		if ( 'cli' === $via ) {
			/* translators: %s: date and time */
			return sprintf( __( '%s · via WP-CLI', 'hej-location' ), $when );
		}

		if ( 'auto' === $via ) {
			/* translators: %s: date and time */
			return sprintf( __( '%s · automatically by the plugin', 'hej-location' ), $when );
		}

		// Stored before 0.4.0 without a user: it is unknown how.
		if ( false === $user ) {
			return $when;
		}

		if ( ! is_multisite() ) {
			/* translators: 1: date and time, 2: user name */
			return sprintf( __( '%1$s · by %2$s', 'hej-location' ), $when, $user->display_name );
		}

		$site = get_blog_details( (int) ( $by['site_id'] ?? 0 ) );

		if ( false === $site ) {
			/* translators: 1: date and time, 2: user name */
			return sprintf( __( '%1$s · by %2$s', 'hej-location' ), $when, $user->display_name );
		}

		/* translators: 1: date and time, 2: user name, 3: site name */
		return sprintf( __( '%1$s · by %2$s on %3$s', 'hej-location' ), $when, $user->display_name, $site->blogname );
	}
}
