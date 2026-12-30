<?php
/**
 * Renders the dot map.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Map;

use HejChris\HejLocation\Current\Public_State;
use HejChris\HejLocation\Location\Precision;
use HejChris\HejLocation\Places\Language;
use HejChris\HejLocation\Rest\Database_Controller;
use HejChris\HejLocation\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Server-side SVG dot map of the public post locations.
 *
 * The one renderer for every output (shortcode, theme function, later block
 * and builder elements). Works without JavaScript: dots carry a <title> and
 * a visually hidden list repeats everything for screen readers.
 *
 * Privacy: only Points (public, output coordinates) and, if asked, the
 * current location rounded to its public level, both moved to the nearest
 * grid node. Places with the precision country are never drawn as a dot,
 * only counted in the list.
 *
 * Caching: one transient per parameter set, holding the map revision and the
 * state of the current location it was built for. When either differs, the
 * map is built again and the same transient overwritten, so frequent
 * changes leave no old entries behind.
 *
 * @phpstan-type Args array{region: string, post_types: string[], density: string, show_current: bool, label: string, legend: bool, borders: bool, land: string, accent: string, current_color: string}
 * @phpstan-type Stats array{nodes: int, land: int, gaps: int, border: int, border_style: string, highlighted: int, places: int, posts: int, country_only: int, current: bool, bytes: int, grid_cached: bool, view_box: string, current_x: int, current_y: int}
 * @phpstan-type Marker array{lat: float, lng: float, name: string, country: string, expires_at: string, sig: string}
 * @phpstan-type Row array{type: string, lat: float, lng: float, address: string, precision: string, country: string, count: int, private: int}
 *
 * Admin mode (render_admin(), only the tab Statistics): the caller passes
 * rows with public and private posts (output coordinates, never the exact
 * ones). Private places are drawn as dashed rings, mixed ones as a dot with
 * a ring. Own cache prefix, so neither the live endpoint nor a public map
 * can ever reach such a transient.
 */
final class Renderer {

	/**
	 * Style and script handle.
	 *
	 * @var string
	 */
	public const string HANDLE = 'hejlocation-map';

	/**
	 * Transient prefix of rendered maps.
	 *
	 * @var string
	 */
	public const string CACHE_PREFIX = 'hejlocation_map_svg_';

	/**
	 * Transient prefix of admin maps (tab Statistics). Never matches the
	 * pattern of stored_args(), so the live endpoint cannot read them.
	 *
	 * @var string
	 */
	public const string ADMIN_CACHE_PREFIX = 'hejlocation_map_admin_';

	/**
	 * Placeholder for the per-page ID in cached markup.
	 *
	 * @var string
	 */
	private const string UID = '__HEJLOCATION_MAP_UID__';

	/**
	 * Fallback colours as presentation attributes (feeds, no CSS). The
	 * stylesheet overrides them with the CSS variables.
	 *
	 * @var array<string, string>
	 */
	private const array COLORS = array(
		'land'    => '#d5d9de',
		'border'  => '#b3bac2',
		'level-1' => '#f4bfa3',
		'level-2' => '#eb8f60',
		'level-3' => '#d9602b',
		'level-4' => '#a93b10',
		'current' => '#1f6fd1',
	);

	/**
	 * Number of maps on this page, for unique IDs.
	 *
	 * @var int
	 */
	private static int $instance = 0;

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Post locations.
	 *
	 * @var Points
	 */
	private Points $points;

	/**
	 * Public state of the current location.
	 *
	 * @var Public_State
	 */
	private Public_State $state;

	/**
	 * Creates the renderer.
	 *
	 * @param Settings|null     $settings Settings; a new instance if omitted.
	 * @param Points|null       $points   Post locations; a new instance if omitted.
	 * @param Public_State|null $state    Current location; a new instance if omitted.
	 */
	public function __construct( ?Settings $settings = null, ?Points $points = null, ?Public_State $state = null ) {
		$this->settings = $settings ?? new Settings();
		$this->points   = $points ?? new Points( $this->settings );
		$this->state    = $state ?? new Public_State();
	}

	/**
	 * Registers style and script (enqueued only where a map is rendered).
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_assets' ) );
	}

	/**
	 * Registers the assets.
	 *
	 * @return void
	 */
	public function register_assets(): void {
		wp_register_style( self::HANDLE, HEJLOCATION_URL . 'assets/css/map.css', array(), HEJLOCATION_VERSION );
		wp_register_script(
			self::HANDLE,
			HEJLOCATION_URL . 'assets/js/map.js',
			array(),
			HEJLOCATION_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * Normalized arguments: every value checked against a whitelist.
	 *
	 * @param array<mixed> $raw Raw arguments (shortcode attributes, function arguments).
	 * @return Args
	 */
	public function args( array $raw ): array {
		$region  = Region::parse( $raw['region'] ?? 'world' ) ?? Region::world();
		$enabled = $this->settings->enabled_post_types();
		$types   = $raw['post_types'] ?? array();
		$types   = is_string( $types ) ? explode( ',', $types ) : ( is_array( $types ) ? $types : array() );
		$types   = array_values( array_intersect( $enabled, array_map( static fn( mixed $t ): string => is_string( $t ) ? sanitize_key( trim( $t ) ) : '', $types ) ) );
		$density = is_string( $raw['density'] ?? null ) && isset( Grid::DENSITIES[ $raw['density'] ] ) ? $raw['density'] : 'normal';
		$label   = isset( $raw['label'] ) && is_scalar( $raw['label'] ) ? sanitize_text_field( (string) $raw['label'] ) : '';

		sort( $types );

		return array(
			'region'        => $region->key(),
			// Nothing valid asked for: all enabled post types.
			'post_types'    => $types,
			'density'       => $density,
			'show_current'  => filter_var( $raw['show_current'] ?? false, FILTER_VALIDATE_BOOLEAN ),
			'label'         => $label,
			'legend'        => filter_var( $raw['legend'] ?? false, FILTER_VALIDATE_BOOLEAN ),
			// On unless asked otherwise, also for maps saved before the option existed.
			'borders'       => filter_var( $raw['borders'] ?? true, FILTER_VALIDATE_BOOLEAN ),
			'land'          => Colors::sanitize( $raw['land'] ?? '' ),
			'accent'        => Colors::sanitize( $raw['accent'] ?? '' ),
			'current_color' => Colors::sanitize( $raw['current_color'] ?? '' ),
		);
	}

	/**
	 * Markup of a map, from the cache if it is still current.
	 *
	 * @param array<mixed> $raw Raw arguments.
	 * @return string Empty without map data.
	 */
	public function render( array $raw = array() ): string {
		$args   = $this->args( $raw );
		$result = $this->cached( $args );

		if ( '' === $result['svg'] ) {
			return '';
		}

		wp_enqueue_style( self::HANDLE );
		wp_enqueue_script( self::HANDLE );

		$markup = str_replace( self::UID, 'hej-location-map-' . ( ++self::$instance ), $result['svg'] );

		/**
		 * Filters the markup of a map.
		 *
		 * @since 0.5.0
		 *
		 * @param string $markup Markup.
		 * @param array  $args   Normalized arguments (region, post_types, density, show_current, label,
		 *                       legend, borders, land, accent, current_color).
		 */
		$filtered = apply_filters( 'hejlocation_map_svg', $markup, $args );

		return is_string( $filtered ) ? $filtered : $markup;
	}

	/**
	 * Admin map with public and private places (tab Statistics only).
	 *
	 * Not reachable through args(): no shortcode, block or element can ask
	 * for it. No current location, no live update, no map_svg filter (that
	 * filter is for public maps).
	 *
	 * @param array<mixed>    $raw  Raw arguments (region, density, label, borders).
	 * @param array<int, Row> $rows Places with public and private posts.
	 * @return string Empty without map data.
	 */
	public function render_admin( array $raw, array $rows ): string {
		$args                 = $this->args( $raw );
		$args['show_current'] = false;
		$args['legend']       = true;
		$key                  = self::ADMIN_CACHE_PREFIX . md5( (string) wp_json_encode( array( $args, self::border_style( $args ), get_locale(), Map_Data::hash(), HEJLOCATION_VERSION ) ) );
		$revision             = Points::revision();
		$stored               = get_transient( $key );

		if ( is_array( $stored ) && ( $stored['map_rev'] ?? 0 ) === $revision && is_string( $stored['svg'] ?? null ) ) {
			$svg = $stored['svg'];
		} else {
			$svg = $this->build( $args, null, '', $rows )['svg'];

			if ( '' !== $svg ) {
				set_transient(
					$key,
					array(
						'map_rev' => $revision,
						'svg'     => $svg,
					),
					WEEK_IN_SECONDS
				);
			}
		}

		if ( '' === $svg ) {
			return '';
		}

		wp_enqueue_style( self::HANDLE );
		wp_enqueue_script( self::HANDLE );

		return str_replace( self::UID, 'hej-location-map-' . ( ++self::$instance ), $svg );
	}

	/**
	 * Markup and figures, from the cache if it is still current.
	 *
	 * @param array $args Normalized arguments.
	 * @phpstan-param Args $args
	 * @return array{svg: string, stats: Stats, hit: bool, key: string}
	 */
	public function cached( array $args ): array {
		$key      = $this->cache_key( $args );
		$revision = Points::revision();
		$marker   = $args['show_current'] ? $this->marker() : null;
		$sig      = null === $marker ? '' : $marker['sig'];
		$stored   = get_transient( $key );

		if ( is_array( $stored ) && ( $stored['map_rev'] ?? 0 ) === $revision && ( $stored['current_sig'] ?? null ) === $sig && is_string( $stored['svg'] ?? null ) && is_array( $stored['stats'] ?? null ) && isset( $stored['stats']['view_box'] ) ) {
			/**
			 * Written by this class.
			 *
			 * @var Stats $stats
			 */
			$stats = $stored['stats'];

			return array(
				'svg'   => $stored['svg'],
				'stats' => $stats,
				'hit'   => true,
				'key'   => $key,
			);
		}

		$built = $this->build( $args, $marker, $key );

		if ( '' !== $built['svg'] ) {
			set_transient(
				$key,
				array(
					'map_rev'     => $revision,
					'current_sig' => $sig,
					// The live endpoint rebuilds from these: it accepts only
					// keys of maps a page has rendered, never free parameters.
					'args'        => $args,
					'svg'         => $built['svg'],
					'stats'       => $built['stats'],
				),
				WEEK_IN_SECONDS
			);
		}

		return array(
			'svg'   => $built['svg'],
			'stats' => $built['stats'],
			'hit'   => false,
			'key'   => $key,
		);
	}

	/**
	 * Transient name for a parameter set (without any revision).
	 *
	 * @param array $args Normalized arguments.
	 * @phpstan-param Args $args
	 * @return string
	 */
	public function cache_key( array $args ): string {
		return self::CACHE_PREFIX . md5( (string) wp_json_encode( array( $args, self::border_style( $args ), get_locale(), Map_Data::hash(), HEJLOCATION_VERSION ) ) );
	}

	/**
	 * Border style asked for: none without borders, else auto, gap or shade
	 * from the filter.
	 *
	 * The style auto is decided by the dot spacing (Grid::GAP_MAX_KM). That follows
	 * from the arguments, the map data and, for an auto frame, the places,
	 * whose changes raise the map revision anyway; so the key holds the
	 * effective style without building the grid first.
	 *
	 * @param array $args Normalized arguments.
	 * @phpstan-param Args $args
	 * @return string none, auto, gap or shade.
	 */
	public static function border_style( array $args ): string {
		if ( ! $args['borders'] ) {
			return 'none';
		}

		/**
		 * Filters how a map with country borders draws them.
		 *
		 * The default auto leaves a gap of one dot where dots are at most
		 * Grid::GAP_MAX_KM (30 km) apart and else draws the dots at a border a
		 * little darker. gap or shade force one of them.
		 *
		 * @since 0.9.0
		 *
		 * @param string $style auto, gap or shade.
		 * @param array  $args  Normalized arguments of the map.
		 */
		$style = apply_filters( 'hejlocation_map_border_style', 'auto', $args );

		return in_array( $style, array( 'auto', 'gap', 'shade' ), true ) ? $style : 'auto';
	}

	/**
	 * Arguments of a map a page has rendered, by its cache key.
	 *
	 * @param string $key Cache key (CACHE_PREFIX and md5).
	 * @return Args|null Null for an unknown or invalid key.
	 */
	public function stored_args( string $key ): ?array {
		if ( 1 !== preg_match( '/^' . preg_quote( self::CACHE_PREFIX, '/' ) . '[0-9a-f]{32}$/', $key ) ) {
			return null;
		}

		$stored = get_transient( $key );

		if ( ! is_array( $stored ) || ! is_array( $stored['args'] ?? null ) ) {
			return null;
		}

		// Normalized again: the transient is trusted no more than input.
		$args = $this->args( $stored['args'] );

		return $this->cache_key( $args ) === $key ? $args : null;
	}

	/**
	 * Builds a map without the cache.
	 *
	 * @param array                $args   Normalized arguments.
	 * @phpstan-param Args $args
	 * @param Marker|null          $marker Current location marker.
	 * @param string               $cache_key Cache key, for the live update of the current location ('' without).
	 * @param array<int, Row>|null $rows Admin mode: places with public and private posts; null for the public Points.
	 * @return array{svg: string, stats: Stats}
	 */
	public function build( array $args, ?array $marker = null, string $cache_key = '', ?array $rows = null ): array {
		$stats = array(
			'nodes'        => 0,
			'land'         => 0,
			'gaps'         => 0,
			'border'       => 0,
			'border_style' => 'none',
			'highlighted'  => 0,
			'places'       => 0,
			'posts'        => 0,
			'country_only' => 0,
			'current'      => false,
			'bytes'        => 0,
			'grid_cached'  => false,
			'view_box'     => '',
			'current_x'    => -1,
			'current_y'    => -1,
		);

		if ( ! Map_Data::is_available() ) {
			return array(
				'svg'   => '',
				'stats' => $stats,
			);
		}

		$admin  = null !== $rows;
		$rows ??= array_map( static fn( array $row ): array => $row + array( 'private' => 0 ), $this->points->rows() );
		$region = Region::parse( $args['region'] ) ?? Region::world();
		$lang   = Language::current();
		$types  = array() !== $args['post_types'] ? $args['post_types'] : $this->settings->enabled_post_types();

		// Split into dots and country-only places.
		$places  = array();
		$country = array();
		foreach ( $rows as $row ) {
			if ( ! in_array( $row['type'], $types, true ) ) {
				continue;
			}

			$iso = '' !== $row['country'] ? $row['country'] : self::iso_at( $row['lat'], $row['lng'] );

			if ( Precision::COUNTRY->value === $row['precision'] ) {
				if ( '' !== $iso && $region->lists_country( $iso ) ) {
					$country[ $iso ] = ( $country[ $iso ] ?? 0 ) + $row['count'];
				}
				continue;
			}

			if ( $region->includes_country( $iso ) ) {
				$places[] = $row;
			}
		}

		if ( null !== $marker && ! $region->includes_country( '' !== $marker['country'] ? $marker['country'] : self::iso_at( $marker['lat'], $marker['lng'] ) ) ) {
			$marker = null;
		}

		$coords = array();
		$isos   = array();
		foreach ( $places as $place ) {
			$coords[] = array( $place['lat'], $place['lng'] );
			$isos[]   = '' !== $place['country'] ? $place['country'] : self::iso_at( $place['lat'], $place['lng'] );
		}
		if ( null !== $marker ) {
			$coords[] = array( $marker['lat'], $marker['lng'] );
			$isos[]   = '' !== $marker['country'] ? $marker['country'] : self::iso_at( $marker['lat'], $marker['lng'] );
		}

		// Auto draws the countries of the places; the frame takes in every
		// place, also one outside the main area of its country.
		$drawn = 'auto' === $region->type() ? ( Region::for_places( $isos ) ?? $region ) : $region;
		$fixed = 'world' === $region->type() || 'continent' === $region->type();
		$frame = $fixed ? $region->frame() : $drawn->frame( $coords );
		$west  = $fixed ? $region->west() : $drawn->west( $coords );
		$grid  = Grid::for_region( $drawn, $frame, $args['density'], $west, self::border_style( $args ) );
		$own   = 'gap' === $grid->border_style();

		// Places to their nodes.
		$nodes = array();
		foreach ( $places as $i => $place ) {
			$node = $grid->locate( $place['lat'], $place['lng'], $own ? self::index_of( $isos[ $i ], $place['lat'], $place['lng'] ) : 0 );
			if ( null === $node ) {
				continue;
			}
			$key = $node[1] * $grid->cols() + $node[0];
			if ( ! isset( $nodes[ $key ] ) ) {
				$nodes[ $key ] = array(
					'col'       => $node[0],
					'row'       => $node[1],
					'count'     => 0,
					'private'   => 0,
					'addresses' => array(),
				);
			}
			$nodes[ $key ]['count']                += $place['count'];
			$nodes[ $key ]['private']              += min( $place['count'], $place['private'] );
			$address                                = '' !== trim( $place['address'] ) ? trim( $place['address'] ) : ( '' !== $place['country'] ? Map_Data::country_name( $place['country'], $lang ) : '' );
			$nodes[ $key ]['addresses'][ $address ] = ( $nodes[ $key ]['addresses'][ $address ] ?? 0 ) + $place['count'];
			++$stats['places'];
			$stats['posts'] += $place['count'];
		}
		ksort( $nodes );

		$current = null;
		if ( null !== $marker ) {
			$node = $grid->locate( $marker['lat'], $marker['lng'], $own ? self::index_of( (string) end( $isos ), $marker['lat'], $marker['lng'] ) : 0 );
			if ( null !== $node ) {
				$current = array(
					'col'    => $node[0],
					'row'    => $node[1],
					'marker' => $marker,
				);
			}
		}

		$max = array() === $nodes ? 1 : max( array_column( $nodes, 'count' ) );

		arsort( $country );
		$country_posts = array_sum( $country );
		$country_names = array_map( static fn( string $iso ): string => Map_Data::country_name( $iso, $lang ), array_keys( $country ) );

		$svg = $this->markup( $args, $grid, $nodes, $max, $current, $country_posts, $country_names, $stats['posts'], $cache_key, $admin );

		$stats['nodes']        = $grid->node_count();
		$stats['land']         = $grid->land_count();
		$stats['gaps']         = $grid->gap_count();
		$stats['border']       = $grid->border_count();
		$stats['border_style'] = $grid->border_style();
		$stats['highlighted']  = count( $nodes );
		$stats['country_only'] = $country_posts;
		$stats['current']      = null !== $current;
		$stats['bytes']        = strlen( $svg );
		$stats['grid_cached']  = $grid->is_cached();
		$stats['view_box']     = self::view_box( $grid );
		$stats['current_x']    = null === $current ? -1 : $current['col'] * Grid::UNIT + intdiv( Grid::UNIT, 2 );
		$stats['current_y']    = null === $current ? -1 : $current['row'] * Grid::UNIT + intdiv( Grid::UNIT, 2 );

		return array(
			'svg'   => $svg,
			'stats' => $stats,
		);
	}

	/**
	 * The current location as a marker, if it is shown at all.
	 *
	 * Only while it is in use and within its period, at its public level,
	 * and never at the level country (as for posts).
	 *
	 * @return Marker|null
	 */
	public function marker(): ?array {
		$store = $this->state->store();

		if ( ! $store->is_active() ) {
			return null;
		}

		$details  = $this->state->details();
		$location = $store->current();

		if ( null === $details || $details['stale'] || null === $location ) {
			return null;
		}

		$level = $this->state->level( $location );

		if ( Precision::COUNTRY === $level ) {
			return null;
		}

		return array(
			'lat'        => $level->round( $location->latitude ),
			'lng'        => $level->round( $location->longitude ),
			'name'       => $details['name'],
			'country'    => $location->country_code,
			'expires_at' => $details['expires_at'],
			'sig'        => implode( '|', array( $location->revision, $location->set_at, $level->value, $details['expires_at'], $details['name'] ) ),
		);
	}

	/**
	 * Level 1 to 4 of a dot, logarithmic and relative to the strongest dot.
	 *
	 * @param int $count Posts at the dot.
	 * @param int $max   Posts at the strongest dot.
	 * @return int
	 */
	public static function level( int $count, int $max ): int {
		$level = $max <= 1 ? 4 : 1 + (int) floor( 3 * log( max( 1, $count ) ) / log( $max ) );
		$level = max( 1, min( 4, $level ) );

		/**
		 * Filters the level (1 to 4) of a map dot.
		 *
		 * By default logarithmic relative to the strongest dot, which always
		 * gets level 4. Return fixed thresholds here instead if you prefer.
		 *
		 * @since 0.5.0
		 *
		 * @param int $level Level.
		 * @param int $count Posts at the dot.
		 * @param int $max   Posts at the strongest dot of the map.
		 */
		$filtered = apply_filters( 'hejlocation_map_level', $level, $count, $max );

		return is_numeric( $filtered ) ? max( 1, min( 4, (int) $filtered ) ) : $level;
	}

	/**
	 * Name of a dot: the most frequent place, or "Jena, Weimar and 2 more".
	 *
	 * @param array<string, int> $addresses Posts per place name.
	 * @return string
	 */
	public static function dot_name( array $addresses ): string {
		$names = array_keys( $addresses );
		usort( $names, static fn( string $a, string $b ): int => array( $addresses[ $b ], $a ) <=> array( $addresses[ $a ], $b ) );
		$names = array_map( 'strval', $names );
		$named = array_values( array_filter( $names, static fn( string $n ): bool => '' !== $n ) );

		if ( array() === $named ) {
			return __( 'Unnamed place', 'hej-location' );
		}

		if ( 1 === count( $named ) ) {
			return $named[0];
		}

		$short = array_map( static fn( string $n ): string => trim( explode( ',', $n )[0] ), $named );
		$short = array_values( array_unique( $short ) );

		if ( 1 === count( $short ) ) {
			return $named[0];
		}

		if ( 2 === count( $short ) ) {
			/* translators: 1, 2: place names */
			return sprintf( __( '%1$s and %2$s', 'hej-location' ), $short[0], $short[1] );
		}

		$more = count( $short ) - 2;

		/* translators: 1, 2: place names, 3: number of further places */
		return sprintf( _n( '%1$s, %2$s and %3$s more', '%1$s, %2$s and %3$s more', $more, 'hej-location' ), $short[0], $short[1], number_format_i18n( $more ) );
	}

	/**
	 * Label of a dot: "Jena, Germany · 12 posts".
	 *
	 * @param string $name  Name.
	 * @param int    $count Posts.
	 * @return string
	 */
	public static function dot_label( string $name, int $count ): string {
		/* translators: 1: place name, 2: number of posts */
		return sprintf( _n( '%1$s · %2$s post', '%1$s · %2$s posts', $count, 'hej-location' ), $name, number_format_i18n( $count ) );
	}

	/**
	 * The viewBox of a grid.
	 *
	 * @param Grid $grid Grid.
	 * @return string
	 */
	public static function view_box( Grid $grid ): string {
		return '0 0 ' . ( $grid->cols() * Grid::UNIT ) . ' ' . ( $grid->rows() * Grid::UNIT );
	}

	/**
	 * Post counts per level on a map with this strongest dot.
	 *
	 * Taken from level() itself, so a filtered scale shows its real limits.
	 * Levels nobody can reach are left out.
	 *
	 * @param int $max Posts at the strongest dot.
	 * @return array<int, array{0: int, 1: int}> Level => first and last count.
	 */
	public static function legend_ranges( int $max ): array {
		$max    = max( 1, $max );
		$ranges = array();
		$from   = 1;

		while ( $from <= $max ) {
			$level = self::level( $from, $max );

			// Last count with the same level: binary search, the scale only
			// rises with the count.
			$low  = $from;
			$high = $max;
			while ( $low < $high ) {
				$mid = intdiv( $low + $high + 1, 2 );
				if ( self::level( $mid, $max ) === $level ) {
					$low = $mid;
				} else {
					$high = $mid - 1;
				}
			}

			if ( isset( $ranges[ $level ] ) ) {
				$ranges[ $level ][1] = $low;
			} else {
				$ranges[ $level ] = array( $from, $low );
			}
			$from = $low + 1;
		}

		ksort( $ranges );

		return $ranges;
	}

	/**
	 * Legend below the map: the levels by number of posts and the current location.
	 *
	 * Text, not only colour: "1 · 2–3 · 4+ posts".
	 *
	 * @param int  $max          Posts at the strongest dot (0 without dots).
	 * @param bool $show_current Whether the map may show the current location.
	 * @param bool $drawn        Whether it is drawn now (else the entry is hidden
	 *                           until the live update brings the dot).
	 * @param bool $admin        Admin map: also the shapes of public, private and mixed places.
	 * @return string
	 */
	private static function legend( int $max, bool $show_current, bool $drawn, bool $admin = false ): string {
		$items  = array();
		$ranges = $max > 0 ? self::legend_ranges( $max ) : array();
		$last   = array_key_last( $ranges );

		foreach ( $ranges as $level => [ $from, $to ] ) {
			if ( $from === $to ) {
				$text = number_format_i18n( $from );
			} elseif ( $level === $last ) {
				/* translators: %s: smallest number of posts of the strongest level, e.g. "4+" */
				$text = sprintf( __( '%s+', 'hej-location' ), number_format_i18n( $from ) );
			} else {
				/* translators: 1: first, 2: last number of posts of a level, e.g. "2–3" */
				$text = sprintf( __( '%1$s–%2$s', 'hej-location' ), number_format_i18n( $from ), number_format_i18n( $to ) );
			}

			$items[] = sprintf(
				'<span class="hej-location-map__legend-item"><span class="hej-location-map__swatch is-level-%1$d" aria-hidden="true"></span>%2$s</span>',
				$level,
				esc_html( $text )
			);
		}

		$html = '';
		if ( array() !== $items ) {
			$html = implode( '<span aria-hidden="true"> · </span>', $items )
				/* translators: Noun after the legend of the map, e.g. "1 · 2–3 · 4+ posts". */
				. ' ' . esc_html( _n( 'post', 'posts', $max, 'hej-location' ) );
		}

		if ( $show_current ) {
			$html .= sprintf(
				'<span class="hej-location-map__legend-item is-current" data-hej-current-legend=""%1$s>%2$s<span class="hej-location-map__swatch is-current" aria-hidden="true"></span>%3$s</span>',
				$drawn ? '' : ' hidden',
				'' !== $html ? '<span aria-hidden="true"> · </span>' : '',
				esc_html__( 'current location', 'hej-location' )
			);
		}

		if ( $admin ) {
			// Shape, not only colour: filled, dashed ring, dot with ring.
			$shapes = array(
				'is-public'  => __( 'public', 'hej-location' ),
				'is-private' => __( 'private', 'hej-location' ),
				'is-mixed'   => __( 'public and private', 'hej-location' ),
			);
			$parts  = array();
			foreach ( $shapes as $class => $text ) {
				$parts[] = sprintf(
					'<span class="hej-location-map__legend-item"><svg class="hej-location-map__shape %1$s" viewBox="0 0 20 20" width="16" height="16" aria-hidden="true" focusable="false">%2$s</svg>%3$s</span>',
					esc_attr( $class ),
					self::shape( $class, 10, 10, 4 ),
					esc_html( $text )
				);
			}
			$html .= '<span class="hej-location-map__legend-shapes">' . implode( '<span aria-hidden="true"> · </span>', $parts ) . '</span>';
		}

		if ( '' === $html ) {
			return '';
		}

		return '<figcaption class="hej-location-map__legend"><span class="hej-location-visually-hidden">' . esc_html__( 'Legend:', 'hej-location' ) . ' </span>' . $html . '</figcaption>';
	}

	/**
	 * Inner SVG of an admin shape: filled dot, dashed ring or both.
	 *
	 * @param string    $shape  is-public, is-private or is-mixed.
	 * @param int       $cx     Centre x.
	 * @param int       $cy     Centre y.
	 * @param float|int $radius Radius of the dot.
	 * @param string    $fill   Fallback colour.
	 * @return string
	 */
	private static function shape( string $shape, int $cx, int $cy, float|int $radius, string $fill = '#d9602b' ): string {
		$ring = sprintf(
			'<circle class="hej-location-map__ring" cx="%1$d" cy="%2$d" r="%3$s" fill="none" stroke="%4$s" stroke-width="1.5" stroke-dasharray="2 1.5"/>',
			$cx,
			$cy,
			(string) ( $radius + ( 'is-mixed' === $shape ? 3 : 1 ) ),
			esc_attr( $fill )
		);
		$dot  = sprintf( '<circle class="hej-location-map__core" cx="%1$d" cy="%2$d" r="%3$s" fill="%4$s"/>', $cx, $cy, (string) $radius, esc_attr( $fill ) );

		return match ( $shape ) {
			'is-private' => $ring,
			'is-mixed'   => $dot . $ring,
			default      => $dot,
		};
	}

	/**
	 * Builds the markup.
	 *
	 * @param array                                                                                          $args          Arguments.
	 * @phpstan-param Args $args
	 * @param Grid                                                                                           $grid          Grid.
	 * @param array<int, array{col: int, row: int, count: int, private: int, addresses: array<string, int>}> $nodes   Highlighted nodes.
	 * @param int                                                                                            $max           Strongest count.
	 * @param array{col: int, row: int, marker: Marker}|null                                                 $current       Current location.
	 * @param int                                                                                            $country_posts Posts only with a country.
	 * @param string[]                                                                                       $country_names Their countries.
	 * @param int                                                                                            $posts         Posts on the map.
	 * @param string                                                                                         $key           Cache key ('' without).
	 * @param bool                                                                                           $admin         Admin map (public and private places).
	 * @return string
	 */
	private function markup( array $args, Grid $grid, array $nodes, int $max, ?array $current, int $country_posts, array $country_names, int $posts, string $key, bool $admin = false ): string {
		$unit   = Grid::UNIT;
		$half   = intdiv( $unit, 2 );
		$width  = $grid->cols() * $unit;
		$height = $grid->rows() * $unit;
		$title  = '' !== $args['label'] ? $args['label'] : __( 'Map of post locations', 'hej-location' );

		// Land: one path of zero-length segments with round caps, a dot each.
		// Relative moves keep it short (about 8 bytes per dot). Shaded
		// borders get a second path, so a dot is still about 8 bytes.
		$paths = array(
			''           => '',
			' is-border' => '',
		);
		$prev  = array(
			''           => null,
			' is-border' => null,
		);
		foreach ( $grid->land() as [ $c, $r ] ) {
			$x               = $c * $unit + $half;
			$y               = $r * $unit + $half;
			$part            = $grid->is_border( $c, $r ) ? ' is-border' : '';
			$paths[ $part ] .= null === $prev[ $part ] ? "M{$x} {$y}h0" : 'm' . ( $x - $prev[ $part ][0] ) . ' ' . ( $y - $prev[ $part ][1] ) . 'h0';
			$prev[ $part ]   = array( $x, $y );
		}

		$land = '';
		foreach ( $paths as $part => $path ) {
			if ( '' !== $path || '' === $part ) {
				$land .= sprintf(
					'<path class="hej-location-map__land%1$s" d="%2$s" fill="none" stroke="%3$s" stroke-width="6" stroke-linecap="round" aria-hidden="true"/>',
					$part,
					$path,
					self::COLORS[ '' === $part ? 'land' : 'border' ]
				);
			}
		}

		$items = array();
		$dots  = '';
		$first = true;

		foreach ( $nodes as $node ) {
			$level = self::level( $node['count'], $max );
			$label = self::dot_label( self::dot_name( $node['addresses'] ), $node['count'] );

			if ( $admin && $node['private'] > 0 ) {
				/* translators: 1: label of a map dot, e.g. "Jena · 3 posts", 2: number of private posts among them */
				$label   = sprintf( __( '%1$s (%2$s private)', 'hej-location' ), $label, number_format_i18n( $node['private'] ) );
				$class   = $node['private'] >= $node['count'] ? 'is-private' : 'is-mixed';
				$items[] = $label;
				$dots   .= sprintf(
					'<g class="hej-location-map__dot is-level-%1$d %2$s" role="img" tabindex="%3$d" aria-label="%4$s" data-hej-dot="" data-cx="%7$d" data-cy="%8$d"><title>%5$s</title>%6$s</g>',
					$level,
					$class,
					$first ? 0 : -1,
					esc_attr( $label ),
					esc_html( $label ),
					self::shape( $class, $node['col'] * $unit + $half, $node['row'] * $unit + $half, 3 + $level * 0.5, self::COLORS[ 'level-' . $level ] ),
					$node['col'] * $unit + $half,
					$node['row'] * $unit + $half
				);
				$first   = false;
				continue;
			}

			$items[] = $label;
			$dots   .= sprintf(
				'<circle class="hej-location-map__dot is-level-%1$d" cx="%2$d" cy="%3$d" r="%4$s" fill="%5$s" role="img" tabindex="%6$d" aria-label="%7$s" data-hej-dot=""><title>%8$s</title></circle>',
				$level,
				$node['col'] * $unit + $half,
				$node['row'] * $unit + $half,
				(string) ( 3 + $level * 0.5 ),
				self::COLORS[ 'level-' . $level ],
				$first ? 0 : -1,
				esc_attr( $label ),
				esc_html( $label )
			);
			$first   = false;
		}

		$current_text = '';
		if ( null !== $current ) {
			/* translators: %s: place name */
			$current_text = sprintf( __( 'Current location: %s', 'hej-location' ), $current['marker']['name'] );
			$cx           = $current['col'] * $unit + $half;
			$cy           = $current['row'] * $unit + $half;

			$dots .= sprintf(
				'<g class="hej-location-map__current" data-expires-at="%1$s"><circle class="hej-location-map__pulse" cx="%2$d" cy="%3$d" r="6" fill="none" stroke="%4$s" aria-hidden="true"/><circle class="hej-location-map__dot is-current" cx="%2$d" cy="%3$d" r="5" fill="%4$s" role="img" tabindex="%5$d" aria-label="%6$s" data-hej-dot=""><title>%7$s</title></circle></g>',
				esc_attr( $current['marker']['expires_at'] ),
				$cx,
				$cy,
				self::COLORS['current'],
				$first ? 0 : -1,
				esc_attr( $current_text ),
				esc_html( $current_text )
			);
		}

		// Summary for <desc> and the hidden list.
		$summary = array();
		if ( $posts > 0 ) {
			$summary[] = sprintf(
				/* translators: 1: number of posts with its noun, 2: number of places with its noun */
				__( '%1$s at %2$s.', 'hej-location' ),
				/* translators: %s: number of posts */
				sprintf( _n( '%s post', '%s posts', $posts, 'hej-location' ), number_format_i18n( $posts ) ),
				/* translators: %s: number of places on the map. German needs the dative here ("an 5 Orten"). */
				sprintf( _nx( '%s place', '%s places', count( $nodes ), 'map summary: at … places', 'hej-location' ), number_format_i18n( count( $nodes ) ) )
			);
		}

		$country_text = '';
		if ( $country_posts > 0 ) {
			$country_text = sprintf(
				/* translators: 1: number of posts, 2: list of countries */
				_n( '%1$s post only with a country: %2$s', '%1$s posts only with a country: %2$s', $country_posts, 'hej-location' ),
				number_format_i18n( $country_posts ),
				wp_sprintf( '%l', $country_names )
			);
			$summary[] = $country_text . '.';
		}

		if ( 0 === $posts && 0 === $country_posts ) {
			$summary[] = $admin ? __( 'No post locations yet.', 'hej-location' ) : __( 'No public post locations yet.', 'hej-location' );
		}

		if ( '' !== $current_text ) {
			$summary[] = $current_text . '.';
		}

		$list = '';
		foreach ( $items as $item ) {
			$list .= '<li>' . esc_html( $item ) . '</li>';
		}
		if ( '' !== $country_text ) {
			$list .= '<li>' . esc_html( $country_text ) . '</li>';
		}
		if ( '' !== $current_text ) {
			$list .= '<li data-hej-current="">' . esc_html( $current_text ) . '</li>';
		}

		// Colours chosen in a block or element: CSS variables on the map.
		$style   = Colors::style(
			array(
				'land'          => $args['land'],
				'accent'        => $args['accent'],
				'current_color' => $args['current_color'],
			)
		);
		$classes = 'hej-location-map' . ( '' !== $args['accent'] ? ' has-accent' : '' ) . ( $args['legend'] ? ' has-legend' : '' ) . ( $admin ? ' is-admin' : '' );
		$attrs   = '' !== $style ? ' style="' . esc_attr( $style ) . '"' : '';

		// Only maps asked to show the current location take part in the
		// live update; the endpoint knows them by their cache key alone.
		if ( $args['show_current'] && '' !== $key ) {
			$attrs .= sprintf(
				' data-map="%1$s" data-current-endpoint="%2$s" data-current-label="%3$s"',
				esc_attr( substr( $key, strlen( self::CACHE_PREFIX ) ) ),
				esc_url( rest_url( Database_Controller::REST_NAMESPACE . '/map/current' ) ),
				/* translators: %s: place name. Same text as the label of the current location on the map. */
				esc_attr__( 'Current location: %s', 'hej-location' )
			);
		}

		$legend = $args['legend'] ? self::legend( array() === $nodes ? 0 : $max, $args['show_current'], null !== $current, $admin ) : '';

		// The name goes into aria-label, not into a <title> of the <svg>:
		// browsers show that one as a tooltip over the whole map. <desc> is
		// never shown, so it stays (also for the SVG on its own).
		return sprintf(
			'<figure class="%10$s" data-hej-location-map="" data-hint="%1$s"%11$s>'
				. '<svg class="hej-location-map__svg" viewBox="0 0 %2$d %3$d" role="group" aria-label="%5$s" aria-describedby="%4$s-desc" xmlns="http://www.w3.org/2000/svg">'
				. '<desc id="%4$s-desc">%6$s</desc>'
				. '%7$s'
				. '%8$s'
				. '</svg>'
				. '%9$s'
				. '%12$s'
				. '</figure>',
			esc_attr__( 'Arrow keys move between places, Escape closes the label.', 'hej-location' ),
			$width,
			$height,
			self::UID,
			esc_attr( $title ),
			esc_html( implode( ' ', $summary ) ),
			$land,
			'' !== $dots ? '<g class="hej-location-map__places">' . $dots . '</g>' : '',
			'' !== $list ? '<ul class="hej-location-visually-hidden">' . $list . '</ul>' : '',
			esc_attr( $classes ),
			$attrs,
			$legend
		);
	}

	/**
	 * Country index of a place for the grid: by its code, else (a country
	 * without one) from the raster.
	 *
	 * @param string $iso ISO code ('' unknown).
	 * @param float  $lat Latitude.
	 * @param float  $lng Longitude.
	 * @return int 0 unknown.
	 */
	private static function index_of( string $iso, float $lat, float $lng ): int {
		return '' !== $iso ? ( Map_Data::index_of( $iso ) ?? 0 ) : Map_Data::country_at( $lat, $lng );
	}

	/**
	 * ISO code of the country at a coordinate ('' at sea or unknown).
	 *
	 * @param float $lat Latitude.
	 * @param float $lng Longitude.
	 * @return string
	 */
	private static function iso_at( float $lat, float $lng ): string {
		$country = Map_Data::country( Map_Data::country_at( $lat, $lng ) );

		return null === $country ? '' : $country['iso'];
	}
}
