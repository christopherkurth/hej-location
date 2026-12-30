<?php
/**
 * Settings section "Current location".
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Admin;

use HejChris\HejLocation\Current\Network;
use HejChris\HejLocation\Current\Shortcode;
use HejChris\HejLocation\Current\Store;
use HejChris\HejLocation\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Fields of the current location on the settings page: on/off, source
 * (multisite), period and what shows after it. The precision field is the
 * page's own precision select.
 */
final class Current_Section {

	/**
	 * Section ID.
	 *
	 * @var string
	 */
	public const string SECTION = 'hejlocation_current';

	/**
	 * Row class of the fields that only matter while the main switch is on
	 * (assets/js/settings.js hides them while it is off).
	 *
	 * @var string
	 */
	public const string DEPENDENT = 'hej-location-current-dependent';

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Network helper.
	 *
	 * @var Network
	 */
	private Network $network;

	/**
	 * Creates the section.
	 *
	 * @param Settings     $settings Settings.
	 * @param Network|null $network  Network helper; a new instance if omitted.
	 */
	public function __construct( Settings $settings, ?Network $network = null ) {
		$this->settings = $settings;
		$this->network  = $network ?? new Network();
	}

	/**
	 * Intro: what it is and hints about the source.
	 *
	 * @return void
	 */
	public function render_intro(): void {
		$store   = new Store( $this->network );
		$problem = $store->source_problem();

		echo '<p>' . esc_html__( 'The place where you are right now, shown on your site. It is set in the dashboard or taken from fresh posts with a public location, and it expires after a period.', 'hej-location' ) . '</p>';
		echo '<p>' . wp_kses(
			sprintf(
				/* translators: %s: shortcode */
				__( 'Show it with the shortcode %s.', 'hej-location' ),
				'<code>[' . Shortcode::TAG . ']</code>'
			),
			array( 'code' => array() )
		) . '</p>';

		if ( Store::PROBLEM_DISABLED === $problem ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'The source has turned off the current location. Nothing is shown until it turns it on again.', 'hej-location' ) . '</p></div>';
		} elseif ( Store::PROBLEM_INVALID === $problem ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'The chosen source cannot be followed any more (HEJ Location is not active there, or it follows another site). This site uses its own current location.', 'hej-location' ) . '</p></div>';
		}
	}

	/**
	 * Whether other sites follow this one, so it must keep its own location.
	 *
	 * @return bool
	 */
	public function is_source_locked(): bool {
		return array() !== $this->network->followers( get_current_blog_id() );
	}

	/**
	 * Main switch.
	 *
	 * @return void
	 */
	public function render_enabled(): void {
		?>
		<fieldset>
			<legend class="screen-reader-text"><?php esc_html_e( 'Use current location', 'hej-location' ); ?></legend>
			<label for="hej-location-current-enabled">
				<input type="checkbox" id="hej-location-current-enabled" name="<?php echo esc_attr( Settings::OPTION ); ?>[current_enabled]" value="1" aria-describedby="hej-location-current-enabled-description" <?php checked( $this->settings->current_enabled() ); ?>>
				<?php esc_html_e( 'Use a current location on this site', 'hej-location' ); ?>
			</label>
			<p class="description" id="hej-location-current-enabled-description"><?php esc_html_e( 'Off: no dashboard widget, no checkbox in the editor, nothing is taken from posts and nothing is shown.', 'hej-location' ); ?></p>
		</fieldset>
		<?php
	}

	/**
	 * Source select (multisite only).
	 *
	 * While other sites follow this one, the source is fixed: a plain text
	 * instead of a disabled select, which looks like something to click.
	 *
	 * @return void
	 */
	public function render_source(): void {
		$site_id   = get_current_blog_id();
		$followers = $this->network->followers( $site_id );

		if ( array() !== $followers ) {
			?>
			<p><strong><?php esc_html_e( 'Own location', 'hej-location' ); ?></strong></p>
			<p class="description">
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: comma-separated site names */
						__( 'Also used by: %s. Sites that others follow keep their own location, so this site cannot follow another one.', 'hej-location' ),
						implode( ', ', array_map( array( $this->network, 'site_label' ), $followers ) )
					)
				);
				?>
			</p>
			<?php
			return;
		}

		$value      = $this->settings->current_source_site();
		$candidates = $this->network->candidates( $site_id );
		$linked     = array_filter( $candidates, static fn( array $site ): bool => $site['linked'] );
		$others     = array_filter( $candidates, static fn( array $site ): bool => ! $site['linked'] );
		?>
		<select id="hej-location-current-source" name="<?php echo esc_attr( Settings::OPTION ); ?>[current_source_site]" aria-describedby="hej-location-current-source-description">
			<option value="0" <?php selected( $value, 0 ); ?>><?php esc_html_e( 'Own location', 'hej-location' ); ?></option>
			<?php if ( array() !== $linked ) : ?>
				<optgroup label="<?php esc_attr_e( 'Linked through MSLS', 'hej-location' ); ?>">
					<?php $this->render_options( $linked, $value ); ?>
				</optgroup>
			<?php endif; ?>
			<?php if ( array() !== $others ) : ?>
				<optgroup label="<?php esc_attr_e( 'Other sites', 'hej-location' ); ?>">
					<?php $this->render_options( $others, $value ); ?>
				</optgroup>
			<?php endif; ?>
		</select>
		<p class="description" id="hej-location-current-source-description">
			<?php esc_html_e( 'Follow the current location of another site instead of keeping an own one. Only sites with their own location and HEJ Location active are offered.', 'hej-location' ); ?>
		</p>
		<?php
	}

	/**
	 * Options of the source select.
	 *
	 * @param array<array{id: int, name: string, url: string, linked: bool, enabled: bool}> $sites Sites.
	 * @param int                                                                           $value Selected site.
	 * @return void
	 */
	private function render_options( array $sites, int $value ): void {
		foreach ( $sites as $site ) {
			$label = $this->network->site_label( $site['id'] );

			if ( ! $site['enabled'] ) {
				/* translators: %s: site name and address */
				$label = sprintf( __( '%s – switched off', 'hej-location' ), $label );
			}
			?>
			<option value="<?php echo esc_attr( (string) $site['id'] ); ?>" <?php selected( $value, $site['id'] ); ?>><?php echo esc_html( $label ); ?></option>
			<?php
		}
	}

	/**
	 * Period in hours.
	 *
	 * @return void
	 */
	public function render_ttl(): void {
		$hours = (int) ( $this->settings->current_ttl() / HOUR_IN_SECONDS );
		?>
		<input type="number" class="small-text" id="hej-location-current-ttl" name="<?php echo esc_attr( Settings::OPTION ); ?>[current_ttl]" value="<?php echo esc_attr( (string) $hours ); ?>" min="<?php echo esc_attr( (string) Settings::TTL_RANGE[0] ); ?>" max="<?php echo esc_attr( (string) Settings::TTL_RANGE[1] ); ?>" step="1" aria-describedby="hej-location-current-ttl-description">
		<?php esc_html_e( 'hours', 'hej-location' ); ?>
		<p class="description" id="hej-location-current-ttl-description"><?php esc_html_e( 'How long the location counts as current after you were there (1 to 24 hours).', 'hej-location' ); ?></p>
		<?php
	}

	/**
	 * What shows after the period.
	 *
	 * @return void
	 */
	public function render_stale_mode(): void {
		$value = $this->settings->current_stale_mode();
		$modes = array(
			'last' => __( 'Show "Last in …" with the time', 'hej-location' ),
			'hide' => __( 'Hide', 'hej-location' ),
		);
		?>
		<fieldset>
			<legend class="screen-reader-text"><?php esc_html_e( 'After the period', 'hej-location' ); ?></legend>
			<?php foreach ( $modes as $mode => $label ) : ?>
				<label>
					<input type="radio" name="<?php echo esc_attr( Settings::OPTION ); ?>[current_stale_mode]" value="<?php echo esc_attr( $mode ); ?>" <?php checked( $value, $mode ); ?>>
					<?php echo esc_html( $label ); ?>
				</label><br>
			<?php endforeach; ?>
		</fieldset>
		<?php
	}
}
