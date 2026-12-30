<?php
/**
 * Tab "Statistics" of the settings page.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Admin;

use HejChris\HejLocation\Map\Map_Data;
use HejChris\HejLocation\Map\Renderer as Map_Renderer;
use HejChris\HejLocation\Places\Language;
use HejChris\HejLocation\Settings\Settings;
use HejChris\HejLocation\Settings\Settings_Page;
use HejChris\HejLocation\Stats\Statistics;

defined( 'ABSPATH' ) || exit;

/**
 * Figures and the admin map of the current site; display only, no form.
 *
 * Shows private locations, so it is only rendered inside the settings page
 * (manage_options). The admin map is the one way to the admin mode of
 * Map\Renderer.
 */
final class Stats_Section {

	/**
	 * Map views of the switcher: query value => Region value. The first is the default.
	 *
	 * @var array<string, string>
	 */
	public const array VIEWS = array(
		'auto'   => 'auto',
		'europe' => 'continent:EU',
		'world'  => 'world',
	);

	/**
	 * Statistics.
	 *
	 * @var Statistics
	 */
	private Statistics $statistics;

	/**
	 * Map renderer.
	 *
	 * @var Map_Renderer
	 */
	private Map_Renderer $map;

	/**
	 * Creates the section.
	 *
	 * @param Settings          $settings   Settings.
	 * @param Statistics|null   $statistics Statistics; a new instance if omitted.
	 * @param Map_Renderer|null $map        Map renderer; a new instance if omitted.
	 */
	public function __construct( Settings $settings, ?Statistics $statistics = null, ?Map_Renderer $map = null ) {
		$this->statistics = $statistics ?? new Statistics( $settings );
		$this->map        = $map ?? new Map_Renderer( $settings );
	}

	/**
	 * Renders the tab.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$data = $this->statistics->data();

		if ( array() === $data['types'] ) {
			echo '<p>' . esc_html__( 'No post types are enabled yet. Choose them in the tab General.', 'hej-location' ) . '</p>';
			return;
		}

		$lang    = Language::current();
		$view    = self::current_view();
		$borders = self::current_borders();
		?>
		<p><?php esc_html_e( 'Published posts of the enabled post types. Private locations are only shown here.', 'hej-location' ); ?></p>
		<div class="hej-location-stats">
			<div class="hej-location-stats__figures">
				<h2><?php esc_html_e( 'Posts with a location', 'hej-location' ); ?></h2>
				<table class="widefat striped hej-location-stats__table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Post type', 'hej-location' ); ?></th>
							<th scope="col"><?php esc_html_e( 'With location', 'hej-location' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Public', 'hej-location' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Private', 'hej-location' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $data['types'] as $type => $counts ) : ?>
							<?php $object = get_post_type_object( $type ); ?>
							<tr>
								<th scope="row"><?php echo esc_html( null !== $object ? $object->labels->name : $type ); ?></th>
								<td>
									<?php
									echo esc_html(
										sprintf(
											/* translators: 1: posts with a location, 2: published posts */
											__( '%1$s of %2$s', 'hej-location' ),
											number_format_i18n( $counts['located'] ),
											number_format_i18n( $counts['total'] )
										)
									);
									?>
								</td>
								<td><?php echo esc_html( number_format_i18n( $counts['public'] ) ); ?></td>
								<td><?php echo esc_html( number_format_i18n( $counts['private'] ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>

				<p class="hej-location-stats__countries">
					<?php
					$countries = $this->statistics->country_count( true );
					echo esc_html(
						sprintf(
							/* translators: %s: number of countries */
							_n( 'Locations in %s country.', 'Locations in %s countries.', $countries, 'hej-location' ),
							number_format_i18n( $countries )
						)
					);
					?>
				</p>

				<?php
				$this->render_list(
					__( 'Top 5 places', 'hej-location' ),
					$data['places'],
					static fn( string $name ): string => $name
				);
				$this->render_list(
					__( 'Top 5 countries', 'hej-location' ),
					$data['countries'],
					static fn( string $iso ): string => Map_Data::country_name( $iso, $lang )
				);
				?>
			</div>

			<div class="hej-location-stats__aside">
				<h2><?php esc_html_e( 'Map', 'hej-location' ); ?></h2>
				<div class="hej-location-stats__map">
					<?php
					$map = $this->map->render_admin(
						array(
							'region'  => self::VIEWS[ $view ],
							'density' => 'normal',
							'borders' => $borders,
							'label'   => __( 'Map of all post locations, public and private', 'hej-location' ),
						),
						$data['rows']
					);
					echo $map; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG markup built and escaped by Map\Renderer.

					// After the map, outside its <figure>: the box's grid puts it beside the legend.
					$this->render_views( $view, $borders );
					?>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * The map view asked for, from a whitelist.
	 *
	 * @return string A key of VIEWS.
	 */
	public static function current_view(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only chooses the map frame to show; nothing is changed.
		$view = isset( $_GET['region'] ) && is_string( $_GET['region'] ) ? sanitize_key( wp_unslash( $_GET['region'] ) ) : '';

		return isset( self::VIEWS[ $view ] ) ? $view : (string) array_key_first( self::VIEWS );
	}

	/**
	 * Whether the map shows country borders: only from the query, off with
	 * borders=0, on without it (or with borders=1).
	 *
	 * @return bool
	 */
	public static function current_borders(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only chooses how the map is drawn; nothing is changed.
		$value = isset( $_GET['borders'] ) && is_string( $_GET['borders'] ) ? sanitize_key( wp_unslash( $_GET['borders'] ) ) : '';

		return '0' !== $value;
	}

	/**
	 * Link to the tab with a view and the border switch. Only borders=0 is
	 * ever written: on is the plain link, as when the tab is opened.
	 *
	 * @param string $view    A key of VIEWS.
	 * @param bool   $borders Country borders.
	 * @return string
	 */
	public static function view_url( string $view, bool $borders ): string {
		$url = Settings_Page::url( 'stats' );

		if ( array_key_first( self::VIEWS ) !== $view ) {
			$url = add_query_arg( 'region', $view, $url );
		}

		return $borders ? $url : add_query_arg( 'borders', '0', $url );
	}

	/**
	 * Switcher for the map frame and the borders: plain links, so it works without JavaScript.
	 *
	 * @param string $current Current view.
	 * @param bool   $borders Whether the map shows country borders.
	 * @return void
	 */
	private function render_views( string $current, bool $borders ): void {
		$labels = array(
			'auto'   => _x( 'Automatic', 'map frame', 'hej-location' ),
			'europe' => _x( 'Europe', 'map frame', 'hej-location' ),
			'world'  => _x( 'World', 'map frame', 'hej-location' ),
		);
		?>
		<div class="hej-location-stats__views">
			<div class="button-group" role="group" aria-label="<?php esc_attr_e( 'Map frame', 'hej-location' ); ?>">
				<?php foreach ( array_keys( self::VIEWS ) as $view ) : ?>
					<?php $pressed = $current === $view; ?>
					<a
						href="<?php echo esc_url( self::view_url( $view, $borders ) ); ?>"
						class="button button-small<?php echo $pressed ? ' button-primary' : ''; ?>"
						role="button"
						aria-pressed="<?php echo $pressed ? 'true' : 'false'; ?>"
					><?php echo esc_html( $labels[ $view ] ); ?></a>
				<?php endforeach; ?>
			</div>
			<a
				href="<?php echo esc_url( self::view_url( $current, ! $borders ) ); ?>"
				class="button button-small hej-location-stats__toggle"
				role="button"
				aria-pressed="<?php echo $borders ? 'true' : 'false'; ?>"
			><?php esc_html_e( 'Show country borders', 'hej-location' ); ?></a>
		</div>
		<?php
	}

	/**
	 * A top 5 list, public and private side by side.
	 *
	 * @param string                                                         $title  Heading.
	 * @param array{public: array<string, int>, private: array<string, int>} $counts Counts by key.
	 * @param callable(string): string                                       $label  Name of a key.
	 * @return void
	 */
	private function render_list( string $title, array $counts, callable $label ): void {
		$lists = array(
			'public'  => __( 'Public', 'hej-location' ),
			'private' => __( 'Private', 'hej-location' ),
		);
		?>
		<section class="hej-location-stats__list">
			<h2><?php echo esc_html( $title ); ?></h2>
			<?php foreach ( $lists as $visibility => $heading ) : ?>
				<h3><?php echo esc_html( $heading ); ?></h3>
				<?php $top = Statistics::top( $counts[ $visibility ] ); ?>
				<?php if ( array() === $top ) : ?>
					<p class="description"><?php esc_html_e( 'None yet.', 'hej-location' ); ?></p>
				<?php else : ?>
					<ol>
						<?php foreach ( $top as $key => $count ) : ?>
							<li class="is-<?php echo esc_attr( $visibility ); ?>">
								<?php echo esc_html( $label( (string) $key ) ); ?>
								<?php if ( 'private' === $visibility ) : ?>
									<span class="hej-location-stats__badge"><?php esc_html_e( 'private', 'hej-location' ); ?></span>
								<?php endif; ?>
								<span class="hej-location-stats__count">
									<?php
									echo esc_html(
										sprintf(
											/* translators: %s: number of posts */
											_n( '%s post', '%s posts', $count, 'hej-location' ),
											number_format_i18n( $count )
										)
									);
									?>
								</span>
							</li>
						<?php endforeach; ?>
					</ol>
				<?php endif; ?>
			<?php endforeach; ?>
		</section>
		<?php
	}
}
