<?php
/**
 * Location filter in the post list.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Admin;

use HejChris\HejLocation\Location\Visibility;
use HejChris\HejLocation\Meta\Meta_Registry;
use WP_Query;

defined( 'ABSPATH' ) || exit;

/**
 * Filters the post list by location: with, public, private, without.
 *
 * Mirrors the rules of the repository: a post has a location only with
 * _hejlocation_exact, and only geo_public = 1 is public (Visibility). Foreign geo_*
 * without _hejlocation_exact counts as "without location".
 *
 * Only for users who may edit the posts of others (Visibility::can_list_private()):
 * the list shows contributors and authors the posts of others too, and the
 * filter would tell them which of these have a private location.
 */
final class List_Filter {

	/**
	 * Request variable of the selection.
	 *
	 * @var string
	 */
	public const string VAR = 'hejlocation_filter';

	/**
	 * Query variable that marks the list query for where().
	 *
	 * Not registered as a public query variable, so no request can set it.
	 *
	 * @var string
	 */
	private const string QUERY_VAR = 'hejlocation_visibility';

	/**
	 * Screen check.
	 *
	 * @var List_Screen
	 */
	private List_Screen $screen;

	/**
	 * Creates the filter.
	 *
	 * @param List_Screen $screen Screen check.
	 */
	public function __construct( List_Screen $screen ) {
		$this->screen = $screen;
	}

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'restrict_manage_posts', array( $this, 'render' ), 10, 2 );
		add_action( 'pre_get_posts', array( $this, 'apply' ) );
		add_filter( 'posts_where', array( $this, 'where' ), 10, 2 );
	}

	/**
	 * Filter values and their labels.
	 *
	 * @return array<string, string> Empty key: no filter.
	 */
	public static function options(): array {
		return array(
			''        => __( 'All locations', 'hej-location' ),
			'with'    => __( 'With location', 'hej-location' ),
			'public'  => __( 'Public', 'hej-location' ),
			'private' => __( 'Private', 'hej-location' ),
			'without' => __( 'Without location', 'hej-location' ),
		);
	}

	/**
	 * The selected filter value.
	 *
	 * @return string One of the keys of options(); empty for none.
	 */
	public function current(): string {
		// Read-only list filter, like core's own list filters: no nonce needed.
		$value = isset( $_GET[ self::VAR ] ) && is_string( $_GET[ self::VAR ] ) ? sanitize_key( wp_unslash( $_GET[ self::VAR ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter, checked against a whitelist below.

		return in_array( $value, array( 'with', 'public', 'private', 'without' ), true ) ? $value : '';
	}

	/**
	 * Renders the select above the list.
	 *
	 * Not typed: action callback.
	 *
	 * @param mixed $post_type Post type of the list.
	 * @param mixed $which     Position of the table navigation (since WP 4.6).
	 * @return void
	 */
	public function render( $post_type, $which = 'top' ): void {
		if ( 'top' !== $which || ! is_string( $post_type ) || $post_type !== $this->screen->post_type() || ! Visibility::can_list_private( $post_type ) ) {
			return;
		}

		$current = $this->current();
		?>
		<label for="<?php echo esc_attr( self::VAR ); ?>" class="screen-reader-text"><?php esc_html_e( 'Filter by location', 'hej-location' ); ?></label>
		<select name="<?php echo esc_attr( self::VAR ); ?>" id="<?php echo esc_attr( self::VAR ); ?>">
			<?php foreach ( self::options() as $value => $label ) : ?>
				<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $current, $value ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php
	}

	/**
	 * Limits the main query of the post list.
	 *
	 * Not typed: action callback.
	 *
	 * @param mixed $query Query.
	 * @return void
	 */
	public function apply( $query ): void {
		global $pagenow;

		if ( ! $query instanceof WP_Query || ! is_admin() || ! $query->is_main_query() || 'edit.php' !== $pagenow ) {
			return;
		}

		$post_type = $this->screen->post_type();

		if ( null === $post_type || $post_type !== $query->get( 'post_type' ) ) {
			return;
		}

		// The address can be typed without the select, so the right is checked here too.
		if ( ! Visibility::can_list_private( $post_type ) ) {
			return;
		}

		$clause = self::clause( $this->current() );

		if ( null === $clause ) {
			return;
		}

		$meta_query = $query->get( 'meta_query' );
		$meta_query = is_array( $meta_query ) && array() !== $meta_query
			? array(
				'relation' => 'AND',
				$meta_query,
				$clause,
			)
			: array( $clause );

		$query->set( 'meta_query', $meta_query );
		$query->set( self::QUERY_VAR, $this->current() );
	}

	/**
	 * Adds the visibility to the SQL of the list query (public, private).
	 *
	 * Not typed: filter callback.
	 *
	 * @param mixed $where WHERE part.
	 * @param mixed $query Query.
	 * @return mixed
	 */
	public function where( $where, $query = null ) {
		if ( ! is_string( $where ) || ! $query instanceof WP_Query ) {
			return $where;
		}

		return $where . self::visibility_sql( $query->get( self::QUERY_VAR ) );
	}

	/**
	 * SQL condition of the visibility part of a filter value.
	 *
	 * A meta query can ask for a row with 1, but not for "and no row with
	 * another value", so the condition comes from Visibility.
	 *
	 * @param mixed $filter Filter value.
	 * @return string Condition with a leading AND; empty for the other values.
	 */
	private static function visibility_sql( mixed $filter ): string {
		global $wpdb;

		return match ( $filter ) {
			'public'  => ' AND ' . Visibility::sql( $wpdb->posts . '.ID' ),
			'private' => ' AND NOT ' . Visibility::sql( $wpdb->posts . '.ID' ),
			default   => '',
		};
	}

	/**
	 * Meta query clause of a filter value: with or without a location.
	 *
	 * Public and private need a location too; where() adds the visibility.
	 *
	 * @param string $filter Filter value.
	 * @return array<string, string>|null Null for no filter.
	 */
	private static function clause( string $filter ): ?array {
		return match ( $filter ) {
			'with', 'public', 'private' => array(
				'key'     => Meta_Registry::EXACT,
				'compare' => 'EXISTS',
			),
			'without' => array(
				'key'     => Meta_Registry::EXACT,
				'compare' => 'NOT EXISTS',
			),
			default   => null,
		};
	}
}
