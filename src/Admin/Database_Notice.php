<?php
/**
 * Admin notice: only base data loaded.
 *
 * @package HejChris\Location
 */

declare(strict_types=1);

namespace HejChris\Location\Admin;

use HejChris\Location\Database\Engine;
use HejChris\Location\Database\Status;
use HejChris\Location\Settings\Settings_Page;

defined( 'ABSPATH' ) || exit;

/**
 * Suggests loading the full place database.
 *
 * Only on the dashboard and the plugin's settings page, only for users who
 * can load it, and each user can hide it for good. No nagging elsewhere.
 */
final class Database_Notice {

	/**
	 * User meta that hides the notice.
	 *
	 * @var string
	 */
	public const string USER_META = 'hej_location_db_notice_dismissed';

	/**
	 * Action of admin-post.php and of the nonce.
	 *
	 * @var string
	 */
	private const string ACTION = 'hej_location_dismiss_db_notice';

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_notices', array( $this, 'render' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'dismiss' ) );
	}

	/**
	 * Renders the notice.
	 *
	 * @return void
	 */
	public function render(): void {
		$screen = get_current_screen();

		if ( null === $screen || ! in_array( $screen->id, array( 'dashboard', 'settings_page_' . Settings_Page::SLUG ), true ) ) {
			return;
		}

		// On SQLite there is nothing to load; the tab says so.
		if ( ! Engine::is_supported() || ! current_user_can( Settings_Page::CAPABILITY ) || Status::is_full() || get_user_meta( get_current_user_id(), self::USER_META, true ) ) {
			return;
		}

		$section = Settings_Page::url( 'database' );
		$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::ACTION ), self::ACTION );
		?>
		<div class="notice notice-info">
			<p>
				<?php esc_html_e( 'HEJ Location only knows countries, regions and capitals so far. Load the full place database to find towns and villages too.', 'hej-location' ); ?>
			</p>
			<p>
				<a href="<?php echo esc_url( $section ); ?>" class="button button-primary"><?php esc_html_e( 'Go to the place database', 'hej-location' ); ?></a>
				<a href="<?php echo esc_url( $dismiss ); ?>" class="button-link"><?php esc_html_e( 'Do not show again', 'hej-location' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * Hides the notice for the current user.
	 *
	 * @return void
	 */
	public function dismiss(): void {
		check_admin_referer( self::ACTION );

		if ( current_user_can( Settings_Page::CAPABILITY ) ) {
			update_user_meta( get_current_user_id(), self::USER_META, 1 );
		}

		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}
}
