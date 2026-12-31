<?php
/**
 * Classic editor meta box.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Editor;

use HejChris\HejLocation\Location\Legacy_Geo;
use HejChris\HejLocation\Location\Location_Input;
use HejChris\HejLocation\Location\Repository;
use HejChris\HejLocation\Media\Post_Images;
use HejChris\HejLocation\Settings\Settings;
use InvalidArgumentException;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Location box for the classic editor and post types without block editor.
 *
 * The same React components as the block editor panel render into the box
 * (build/metabox.js). They write their state into two hidden fields, which
 * are saved with the post on save_post.
 */
final class Meta_Box {

	/**
	 * Meta box ID and container ID.
	 *
	 * @var string
	 */
	public const string ID = 'hej-location';

	/**
	 * Name of the nonce field and start of the nonce action.
	 *
	 * @var string
	 */
	public const string NONCE = 'hejlocation_meta_box';

	/**
	 * Name of the submitted field group.
	 *
	 * @var string
	 */
	public const string FIELD = 'hejlocation';

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Assets.
	 *
	 * @var Assets
	 */
	private Assets $assets;

	/**
	 * Creates the meta box.
	 *
	 * @param Settings $settings Settings.
	 * @param Assets   $assets   Assets.
	 */
	public function __construct( Settings $settings, Assets $assets ) {
		$this->settings = $settings;
		$this->assets   = $assets;
	}

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'add_meta_boxes', array( $this, 'add' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'save_post', array( $this, 'save' ), 10, 2 );
	}

	/**
	 * Adds the box for enabled post types.
	 *
	 * Not typed: action callback.
	 *
	 * @param mixed $post_type Post type.
	 * @param mixed $post      Post.
	 * @return void
	 */
	public function add( $post_type, $post ): void {
		if ( ! is_string( $post_type ) || ! $this->settings->is_enabled( $post_type ) || ! $post instanceof WP_Post ) {
			return;
		}

		add_meta_box(
			self::ID,
			_x( 'Location', 'editor panel title', 'hej-location' ),
			array( $this, 'render' ),
			$post_type,
			'side',
			'default',
			// Classic editor only: the block editor has the panel.
			array( '__back_compat_meta_box' => true )
		);
	}

	/**
	 * Enqueues the script on the classic edit screen of enabled post types.
	 *
	 * Not typed: action callback.
	 *
	 * @param mixed $hook_suffix Admin page.
	 * @return void
	 */
	public function enqueue( $hook_suffix ): void {
		global $post;

		if ( ! in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) || ! $post instanceof WP_Post ) {
			return;
		}

		$screen = get_current_screen();

		if ( ! $screen instanceof \WP_Screen || $screen->is_block_editor() || ! $this->settings->is_enabled( $post->post_type ) || ! current_user_can( 'edit_post', $post->ID ) ) {
			return;
		}

		$repository = new Repository( $this->settings );
		$location   = $repository->get( $post->ID );

		$this->assets->enqueue(
			'metabox',
			array(
				'postId'   => $post->ID,
				'initial'  => array(
					'location' => null === $location ? null : Location_Input::to_array( $location ) + array( 'use_current' => $repository->use_current( $post->ID ) ),
					'legacy'   => null === $location ? ( new Legacy_Geo( $this->settings ) )->find( $post->ID ) : null,
				),
				'imageIds' => ( new Post_Images() )->ids( $post->ID ),
				// For the preview of the checkbox; the server decides on publish.
				'post'     => array(
					'status'  => $post->post_status,
					'dateGmt' => '0000-00-00 00:00:00' === $post->post_date_gmt ? '' : mysql_to_rfc3339( $post->post_date_gmt ) . 'Z',
				),
			)
		);
	}

	/**
	 * Nonce action of one post: a nonce of another post is not accepted.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function nonce_action( int $post_id ): string {
		return self::NONCE . '_' . $post_id;
	}

	/**
	 * Renders the container and the hidden fields.
	 *
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public function render( WP_Post $post ): void {
		wp_nonce_field( self::nonce_action( $post->ID ), self::NONCE );
		?>
		<input type="hidden" name="<?php echo esc_attr( self::FIELD ); ?>[action]" id="hej-location-action" value="keep">
		<input type="hidden" name="<?php echo esc_attr( self::FIELD ); ?>[data]" id="hej-location-data" value="">
		<div id="<?php echo esc_attr( self::ID ); ?>-root" class="hej-location-meta-box">
			<p class="hide-if-js"><?php esc_html_e( 'The location can only be edited with JavaScript enabled.', 'hej-location' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Saves the submitted location.
	 *
	 * Not typed: action callback.
	 *
	 * @param mixed $post_id Post ID.
	 * @param mixed $post    Post.
	 * @return void
	 */
	public function save( $post_id, $post ): void {
		if ( ! is_numeric( $post_id ) || ! $post instanceof WP_Post ) {
			return;
		}

		$post_id = (int) $post_id;

		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}

		// Saved without the meta box (block editor, Quick Edit, code).
		if ( ! isset( $_POST[ self::NONCE ] ) || ! is_string( $_POST[ self::NONCE ] ) ) {
			return;
		}

		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ), self::nonce_action( $post_id ) ) ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		if ( ! $this->settings->is_enabled( $post->post_type ) ) {
			return;
		}

		$fields = isset( $_POST[ self::FIELD ] ) && is_array( $_POST[ self::FIELD ] ) ? wp_unslash( $_POST[ self::FIELD ] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each value is validated below; data is JSON checked by Location_Input.
		$action = isset( $fields['action'] ) && is_string( $fields['action'] ) ? sanitize_key( $fields['action'] ) : 'keep';

		$repository = new Repository( $this->settings );

		if ( 'delete' === $action ) {
			$repository->delete( $post_id );
			return;
		}

		if ( 'save' !== $action || ! isset( $fields['data'] ) || ! is_string( $fields['data'] ) ) {
			return;
		}

		$data = json_decode( $fields['data'], true );

		try {
			$location = Location_Input::from_array( $data );
		} catch ( InvalidArgumentException ) {
			// Invalid input changes nothing: the old location stays.
			return;
		}

		// Before save(): the current location is decided on location_saved.
		if ( is_array( $data ) && isset( $data['use_current'] ) && is_string( $data['use_current'] ) ) {
			$repository->set_use_current( $post_id, $data['use_current'] );
		}

		$repository->save( $post_id, $location );
	}
}
