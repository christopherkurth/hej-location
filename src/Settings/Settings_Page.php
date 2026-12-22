<?php
/**
 * Settings page.
 *
 * @package HejChris\Location
 */

declare(strict_types=1);

namespace HejChris\Location\Settings;

use HejChris\Location\Admin\Cleanup_Section;
use HejChris\Location\Admin\Current_Section;
use HejChris\Location\Admin\Database_Section;
use HejChris\Location\Admin\Stats_Section;
use HejChris\Location\Database\Engine;
use HejChris\Location\Database\Temp_Dir;
use HejChris\Location\Location\Precision;
use HejChris\Location\Map\Renderer as Map_Renderer;

defined( 'ABSPATH' ) || exit;

/**
 * Settings → Places & Location (heading HEJ Location), in tabs: General, Current location, Statistics
 * (no form), Place database (no form), Advanced (with the cleanup tools).
 *
 * Built on the Settings API, which handles the nonce (settings_fields()),
 * the capability check on options.php (option_page_capability_*) and calls
 * Settings::sanitize() before anything is stored.
 */
final class Settings_Page {

	/**
	 * Page slug (options-general.php?page=hej-location).
	 *
	 * @var string
	 */
	public const string SLUG = 'hej-location';

	/**
	 * Option group.
	 *
	 * @var string
	 */
	public const string GROUP = 'hej_location';

	/**
	 * Capability for the page and for saving.
	 *
	 * @var string
	 */
	public const string CAPABILITY = 'manage_options';

	/**
	 * Tabs of the page, the first is the default.
	 *
	 * @var string[]
	 */
	public const array TABS = array( 'general', 'current', 'stats', 'database', 'advanced' );

	/**
	 * Handle of the page's own script and style.
	 *
	 * @var string
	 */
	private const string ASSET = 'hej-location-settings';

	/**
	 * Post type of HEJ Microblog, recommended when present.
	 *
	 * @var string
	 */
	private const string MICROBLOG_POST_TYPE = 'hej_micro';

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Place database section.
	 *
	 * @var Database_Section
	 */
	private Database_Section $database;

	/**
	 * Creates the page.
	 *
	 * @param Settings              $settings Settings.
	 * @param Database_Section|null $database Place database section; a new instance if omitted.
	 */
	public function __construct( Settings $settings, ?Database_Section $database = null ) {
		$this->settings = $settings;
		$this->database = $database ?? new Database_Section();
	}

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( HEJ_LOCATION_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Enqueues the scripts of the page.
	 *
	 * Not typed: other code may call the hook with anything.
	 *
	 * @param mixed $hook_suffix Hook suffix of the current admin page.
	 * @return void
	 */
	public function enqueue( $hook_suffix ): void {
		if ( 'settings_page_' . self::SLUG !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style( self::ASSET, HEJ_LOCATION_URL . 'assets/css/settings.css', array(), HEJ_LOCATION_VERSION );

		// Only where it is used: the database overview measures the tables.
		if ( 'database' === self::current_tab() ) {
			$this->database->enqueue( $hook_suffix );
		}

		if ( 'current' === self::current_tab() ) {
			wp_enqueue_script( self::ASSET, HEJ_LOCATION_URL . 'assets/js/settings.js', array(), HEJ_LOCATION_VERSION, array( 'in_footer' => true ) );
		}

		// In the head, not late from inside the tab.
		if ( 'stats' === self::current_tab() ) {
			wp_enqueue_style( Map_Renderer::HANDLE );
			wp_enqueue_script( Map_Renderer::HANDLE );
		}

		if ( 'advanced' === self::current_tab() ) {
			Cleanup_Section::enqueue();
		}
	}

	/**
	 * The tab shown.
	 *
	 * @return string One of TABS.
	 */
	public static function current_tab(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only chooses the tab to show; nothing is changed.
		$tab = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';

		return in_array( $tab, self::TABS, true ) ? $tab : self::TABS[0];
	}

	/**
	 * Address of a tab.
	 *
	 * @param string $tab One of TABS.
	 * @return string
	 */
	public static function url( string $tab = 'general' ): string {
		$url = admin_url( 'options-general.php?page=' . self::SLUG );

		return self::TABS[0] === $tab ? $url : add_query_arg( 'tab', $tab, $url );
	}

	/**
	 * Page slug of a tab's settings sections.
	 *
	 * @param string $tab Tab.
	 * @return string
	 */
	private static function page( string $tab ): string {
		return self::SLUG . '-' . $tab;
	}

	/**
	 * Adds the page below Settings.
	 *
	 * @return void
	 */
	public function add_page(): void {
		// The menu says what the page is about, like the author's other plugins;
		// the heading and the browser title keep the product name, untranslated.
		add_options_page(
			'HEJ Location',
			__( 'Places & Location', 'hej-location' ),
			self::CAPABILITY,
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Adds the Settings link in the plugin list.
	 *
	 * Not typed: other plugins may pass anything through this filter.
	 *
	 * @param mixed $links Action links.
	 * @return mixed
	 */
	public function action_links( $links ) {
		if ( ! is_array( $links ) || ! current_user_can( self::CAPABILITY ) ) {
			return $links;
		}

		$url = self::url();

		array_unshift(
			$links,
			sprintf( '<a href="%s">%s</a>', esc_url( $url ), esc_html__( 'Settings', 'hej-location' ) )
		);

		return $links;
	}

	/**
	 * Registers the setting, sections and fields.
	 *
	 * @return void
	 */
	public function register_settings(): void {
		register_setting(
			self::GROUP,
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Settings::class, 'sanitize' ),
				'default'           => Settings::defaults(),
				'show_in_rest'      => false,
			)
		);

		add_settings_section( 'hej_location_post_types', __( 'Post types', 'hej-location' ), array( $this, 'render_post_types_intro' ), self::page( 'general' ) );
		add_settings_field( 'hej_location_post_types', __( 'Enabled post types', 'hej-location' ), array( $this, 'render_post_types' ), self::page( 'general' ), 'hej_location_post_types' );

		add_settings_section( 'hej_location_precision', __( 'Precision', 'hej-location' ), array( $this, 'render_precision_intro' ), self::page( 'general' ) );
		add_settings_field(
			'hej_location_storage_precision',
			__( 'Storage precision', 'hej-location' ),
			array( $this, 'render_precision_field' ),
			self::page( 'general' ),
			'hej_location_precision',
			array(
				'key'         => 'storage_precision',
				'label_for'   => 'hej-location-storage-precision',
				'description' => __( 'How precise coordinates are saved. Anything finer is discarded on save.', 'hej-location' ),
			)
		);
		add_settings_field(
			'hej_location_output_precision',
			__( 'Default output precision', 'hej-location' ),
			array( $this, 'render_precision_field' ),
			self::page( 'general' ),
			'hej_location_precision',
			array(
				'key'         => 'output_precision',
				'label_for'   => 'hej-location-output-precision',
				'description' => __( 'How precise a location is shown, unless a post sets its own. It is never finer than the storage precision.', 'hej-location' ),
			)
		);

		add_settings_section( 'hej_location_output', __( 'Output', 'hej-location' ), '__return_false', self::page( 'general' ) );
		add_settings_field( 'hej_location_name_format', __( 'Place name format', 'hej-location' ), array( $this, 'render_name_format' ), self::page( 'general' ), 'hej_location_output' );
		add_settings_field( 'hej_location_schema', __( 'Schema.org', 'hej-location' ), array( $this, 'render_schema' ), self::page( 'general' ), 'hej_location_output' );
		add_settings_field( 'hej_location_glance', __( 'Dashboard', 'hej-location' ), array( $this, 'render_glance' ), self::page( 'general' ), 'hej_location_output' );

		$current   = new Current_Section( $this->settings );
		$page      = self::page( 'current' );
		$dependent = Current_Section::DEPENDENT;
		add_settings_section( Current_Section::SECTION, '', array( $current, 'render_intro' ), $page );
		add_settings_field( 'hej_location_current_enabled', __( 'Use current location', 'hej-location' ), array( $current, 'render_enabled' ), $page, Current_Section::SECTION );
		if ( is_multisite() ) {
			add_settings_field(
				'hej_location_current_source',
				__( 'Source', 'hej-location' ),
				array( $current, 'render_source' ),
				$page,
				Current_Section::SECTION,
				array(
					// A locked source is text, not a field.
					'label_for' => $current->is_source_locked() ? '' : 'hej-location-current-source',
					'class'     => $dependent,
				)
			);
		}
		add_settings_field(
			'hej_location_current_precision',
			__( 'Precision of the current location', 'hej-location' ),
			array( $this, 'render_precision_field' ),
			$page,
			Current_Section::SECTION,
			array(
				'key'         => 'current_precision',
				'label_for'   => 'hej-location-current-precision',
				'class'       => $dependent,
				'description' => __( 'How precise the current location is shown. It is never finer than the level stored when it was set.', 'hej-location' ),
			)
		);
		add_settings_field(
			'hej_location_current_ttl',
			__( 'Period', 'hej-location' ),
			array( $current, 'render_ttl' ),
			$page,
			Current_Section::SECTION,
			array(
				'label_for' => 'hej-location-current-ttl',
				'class'     => $dependent,
			)
		);
		add_settings_field( 'hej_location_current_stale_mode', __( 'After the period', 'hej-location' ), array( $current, 'render_stale_mode' ), $page, Current_Section::SECTION, array( 'class' => $dependent ) );

		add_settings_section( 'hej_location_uninstall', __( 'Uninstall', 'hej-location' ), '__return_false', self::page( 'advanced' ) );
		add_settings_field( 'hej_location_delete_data', __( 'Location data', 'hej-location' ), array( $this, 'render_delete_data' ), self::page( 'advanced' ), 'hej_location_uninstall' );
	}

	/**
	 * Renders the page.
	 *
	 * @return void
	 */
	public function render(): void {
		// The menu already requires the capability; checking again keeps the
		// callback safe if someone hooks it elsewhere.
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		$active = self::current_tab();
		$labels = array(
			'general'  => __( 'General', 'hej-location' ),
			'current'  => __( 'Current location', 'hej-location' ),
			'stats'    => __( 'Statistics', 'hej-location' ),
			'database' => __( 'Place database', 'hej-location' ),
			'advanced' => __( 'Advanced', 'hej-location' ),
		);
		?>
		<div class="wrap hej-location-settings">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e( 'Settings sections', 'hej-location' ); ?>">
				<?php foreach ( $labels as $tab => $label ) : ?>
					<a href="<?php echo esc_url( self::url( $tab ) ); ?>" class="nav-tab<?php echo $active === $tab ? ' nav-tab-active' : ''; ?>"<?php echo $active === $tab ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
			<?php
			if ( 'database' === $active ) {
				// Nothing to save: the database is changed through REST.
				$this->database->render();
			} elseif ( 'stats' === $active ) {
				// Display only; the one way to the admin mode of the map.
				( new Stats_Section( $this->settings ) )->render();
			} else {
				$this->render_form( $active );
			}

			if ( 'advanced' === $active ) {
				( new Cleanup_Section() )->render();
				echo '<h2>' . esc_html__( 'System status', 'hej-location' ) . '</h2>';
				$this->render_status();
			}
			?>
		</div>
		<?php
	}

	/**
	 * Form of one tab.
	 *
	 * The Settings API sends the user back to the referer, which carries the
	 * tab, so the tab stays open after saving.
	 *
	 * @param string $tab Tab.
	 * @return void
	 */
	private function render_form( string $tab ): void {
		?>
		<form action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>" method="post">
			<?php
			settings_fields( self::GROUP );
			?>
			<input type="hidden" name="<?php echo esc_attr( Settings::OPTION . '[' . Settings::TAB_KEY . ']' ); ?>" value="<?php echo esc_attr( $tab ); ?>">
			<?php
			do_settings_sections( self::page( $tab ) );
			submit_button();
			?>
		</form>
		<?php
	}

	/**
	 * Intro of the post types section.
	 *
	 * @return void
	 */
	public function render_post_types_intro(): void {
		echo '<p>' . esc_html__( 'Choose the post types that can have a location.', 'hej-location' ) . '</p>';
	}

	/**
	 * Post type checkboxes.
	 *
	 * @return void
	 */
	public function render_post_types(): void {
		$enabled    = $this->settings->all()['post_types'];
		$post_types = Settings::available_post_types();
		?>
		<fieldset>
			<legend class="screen-reader-text"><?php esc_html_e( 'Enabled post types', 'hej-location' ); ?></legend>
			<?php foreach ( $post_types as $name ) : ?>
				<?php
				$post_type = get_post_type_object( $name );
				if ( null === $post_type ) {
					continue;
				}
				$id          = 'hej-location-post-type-' . $name;
				$checked     = in_array( $name, $enabled, true );
				$recommended = self::MICROBLOG_POST_TYPE === $name && ! $checked;
				?>
				<label for="<?php echo esc_attr( $id ); ?>">
					<input type="checkbox" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( Settings::OPTION ); ?>[post_types][]" value="<?php echo esc_attr( $name ); ?>" <?php checked( $checked ); ?>>
					<?php echo esc_html( $post_type->labels->name ); ?>
					<span class="hej-location-slug"><?php echo esc_html( $name ); ?></span>
					<?php if ( $recommended ) : ?>
						<strong><?php esc_html_e( '(recommended)', 'hej-location' ); ?></strong>
					<?php endif; ?>
				</label><br>
			<?php endforeach; ?>
		</fieldset>
		<?php
	}

	/**
	 * Intro of the precision section.
	 *
	 * @return void
	 */
	public function render_precision_intro(): void {
		echo '<p>' . esc_html__( 'Coarser levels protect your privacy: they show where you were, but not exactly where.', 'hej-location' ) . '</p>';
	}

	/**
	 * Precision select.
	 *
	 * @param array{key: string, label_for: string, description: string, class?: string} $args Field arguments.
	 * @return void
	 */
	public function render_precision_field( array $args ): void {
		$value          = (string) $this->settings->get( $args['key'] );
		$description_id = $args['label_for'] . '-description';
		?>
		<select id="<?php echo esc_attr( $args['label_for'] ); ?>" name="<?php echo esc_attr( Settings::OPTION . '[' . $args['key'] . ']' ); ?>" aria-describedby="<?php echo esc_attr( $description_id ); ?>">
			<?php foreach ( Precision::cases() as $precision ) : ?>
				<option value="<?php echo esc_attr( $precision->value ); ?>" <?php selected( $value, $precision->value ); ?>>
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: precision level, e.g. "Locality", 2: approximate accuracy, e.g. "about 1 km" */
							__( '%1$s (%2$s)', 'hej-location' ),
							$precision->label(),
							$precision->description()
						)
					);
					?>
				</option>
			<?php endforeach; ?>
		</select>
		<p class="description" id="<?php echo esc_attr( $description_id ); ?>"><?php echo esc_html( $args['description'] ); ?></p>
		<?php
	}

	/**
	 * Name format radios.
	 *
	 * @return void
	 */
	public function render_name_format(): void {
		$value   = (string) $this->settings->get( 'name_format' );
		$formats = array(
			'locality_country'        => __( 'Locality, Country', 'hej-location' ),
			'locality_region_country' => __( 'Locality, Region, Country', 'hej-location' ),
		);
		?>
		<fieldset aria-describedby="hej-location-name-format-description">
			<legend class="screen-reader-text"><?php esc_html_e( 'Place name format', 'hej-location' ); ?></legend>
			<?php foreach ( $formats as $format => $label ) : ?>
				<label>
					<input type="radio" name="<?php echo esc_attr( Settings::OPTION ); ?>[name_format]" value="<?php echo esc_attr( $format ); ?>" <?php checked( $value, $format ); ?>>
					<?php echo esc_html( $label ); ?>
				</label><br>
			<?php endforeach; ?>
			<p class="description" id="hej-location-name-format-description"><?php esc_html_e( 'How automatic place names are built.', 'hej-location' ); ?></p>
		</fieldset>
		<?php
	}

	/**
	 * Schema.org checkbox.
	 *
	 * @return void
	 */
	public function render_schema(): void {
		?>
		<fieldset>
			<legend class="screen-reader-text"><?php esc_html_e( 'Schema.org', 'hej-location' ); ?></legend>
			<label for="hej-location-schema">
				<input type="checkbox" id="hej-location-schema" name="<?php echo esc_attr( Settings::OPTION ); ?>[schema]" value="1" aria-describedby="hej-location-schema-description" <?php checked( (bool) $this->settings->get( 'schema' ) ); ?>>
				<?php esc_html_e( 'Add Schema.org data for public locations', 'hej-location' ); ?>
			</label>
			<p class="description" id="hej-location-schema-description"><?php esc_html_e( 'Helps search engines understand where a post was written. Private locations are never included.', 'hej-location' ); ?></p>
		</fieldset>
		<?php
	}

	/**
	 * "At a Glance" checkbox.
	 *
	 * @return void
	 */
	public function render_glance(): void {
		?>
		<fieldset>
			<legend class="screen-reader-text"><?php esc_html_e( 'Dashboard', 'hej-location' ); ?></legend>
			<label for="hej-location-glance">
				<input type="checkbox" id="hej-location-glance" name="<?php echo esc_attr( Settings::OPTION ); ?>[glance]" value="1" aria-describedby="hej-location-glance-description" <?php checked( (bool) $this->settings->get( 'glance' ) ); ?>>
				<?php esc_html_e( 'Show in “At a Glance”', 'hej-location' ); ?>
			</label>
			<p class="description" id="hej-location-glance-description"><?php esc_html_e( 'Adds the number of posts with a location and of countries to the dashboard widget, for everyone who can edit posts. No place names.', 'hej-location' ); ?></p>
		</fieldset>
		<?php
	}

	/**
	 * Delete data checkbox.
	 *
	 * @return void
	 */
	public function render_delete_data(): void {
		?>
		<fieldset>
			<legend class="screen-reader-text"><?php esc_html_e( 'Location data', 'hej-location' ); ?></legend>
			<label for="hej-location-delete-data">
				<input type="checkbox" id="hej-location-delete-data" name="<?php echo esc_attr( Settings::OPTION ); ?>[delete_data]" value="1" aria-describedby="hej-location-delete-data-description" <?php checked( (bool) $this->settings->get( 'delete_data' ) ); ?>>
				<?php esc_html_e( 'Also remove all location data when the plugin is deleted', 'hej-location' ); ?>
			</label>
			<p class="description" id="hej-location-delete-data-description">
				<strong><?php esc_html_e( 'Warning:', 'hej-location' ); ?></strong>
				<?php esc_html_e( 'The locations of all posts on this site are deleted permanently and cannot be restored. Location fields of other plugins stay untouched. Without this option, only the settings are removed.', 'hej-location' ); ?>
			</p>
		</fieldset>
		<?php
	}

	/**
	 * System status (display only).
	 *
	 * @return void
	 */
	public function render_status(): void {
		$checks = array(
			array(
				'ok'      => Engine::is_supported(),
				'label'   => __( 'Database', 'hej-location' ),
				'success' => __( 'MySQL or MariaDB. The place database is available.', 'hej-location' ),
				'notice'  => Engine::notice(),
			),
			array(
				'ok'      => is_ssl(),
				'label'   => __( 'HTTPS', 'hej-location' ),
				'success' => __( 'This site uses HTTPS.', 'hej-location' ),
				'notice'  => __( 'This site does not use HTTPS. Browsers only share the device location over HTTPS.', 'hej-location' ),
			),
			array(
				'ok'      => extension_loaded( 'exif' ),
				'label'   => __( 'PHP extension exif', 'hej-location' ),
				'success' => __( 'Available. Locations can be read from photos.', 'hej-location' ),
				'notice'  => __( 'Not available. Locations cannot be read from photos.', 'hej-location' ),
			),
			array(
				'ok'      => class_exists( 'ZipArchive' ),
				'label'   => __( 'ZipArchive', 'hej-location' ),
				'success' => __( 'Available. The place database is unpacked with ZipArchive.', 'hej-location' ),
				'notice'  => __( 'Not available. The place database is unpacked with PclZip, which is slower.', 'hej-location' ),
			),
			array(
				'ok'      => Temp_Dir::is_writable(),
				'label'   => __( 'Uploads folder', 'hej-location' ),
				'success' => __( 'Writable. The place database can be downloaded.', 'hej-location' ),
				'notice'  => __( 'Not writable. The full place database cannot be downloaded; use WP-CLI with --file instead.', 'hej-location' ),
			),
		);

		$max_execution_time = (int) ini_get( 'max_execution_time' );
		?>
		<ul>
			<?php foreach ( $checks as $check ) : ?>
				<li>
					<?php // The icon is decorative; the status is also stated in words. ?>
					<span class="dashicons <?php echo esc_attr( $check['ok'] ? 'dashicons-yes-alt' : 'dashicons-warning' ); ?>" aria-hidden="true"></span>
					<strong><?php echo esc_html( $check['label'] ); ?>:</strong>
					<?php echo esc_html( $check['ok'] ? __( 'OK', 'hej-location' ) : __( 'Notice', 'hej-location' ) ); ?> –
					<?php echo esc_html( $check['ok'] ? $check['success'] : $check['notice'] ); ?>
				</li>
			<?php endforeach; ?>
			<li>
				<span class="dashicons dashicons-info" aria-hidden="true"></span>
				<strong><?php esc_html_e( 'max_execution_time', 'hej-location' ); ?>:</strong>
				<?php
				echo esc_html(
					0 === $max_execution_time
						? __( 'unlimited', 'hej-location' )
						: sprintf(
							/* translators: %d: seconds */
							_n( '%d second', '%d seconds', $max_execution_time, 'hej-location' ),
							$max_execution_time
						)
				);
				?>
				–
				<?php esc_html_e( 'Information only: the import works in steps of about 10 seconds.', 'hej-location' ); ?>
			</li>
		</ul>
		<?php
	}
}
