<?php
/**
 * Message and retry after a failed setup of the place database.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Admin;

use HejChris\HejLocation\Database\Access;
use HejChris\HejLocation\Database\Engine;
use HejChris\HejLocation\Database\Failure;
use HejChris\HejLocation\Database\Schema;
use HejChris\HejLocation\Database\Upgrader;
use HejChris\HejLocation\Settings\Settings_Page;

defined( 'ABSPATH' ) || exit;

/**
 * Shown in the tab "Place database" to those who may change the database.
 *
 * A plain form instead of the REST routes: it must also work when the
 * controls of the tab have nothing to work on.
 */
final class Database_Retry {

	/**
	 * Action of admin-post.php and of the nonce.
	 *
	 * @var string
	 */
	private const string ACTION = 'hejlocation_retry_db';

	/**
	 * Registers the hook.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'retry' ) );
	}

	/**
	 * Renders the message with the button, if there is anything to report.
	 *
	 * @return void
	 */
	public static function render(): void {
		$failure = Failure::get();

		if ( ! Access::can_manage() || ( null === $failure && Schema::is_ready() ) ) {
			return;
		}

		$error = $failure['error'] ?? '';
		?>
		<div class="notice notice-error inline">
			<p><strong><?php esc_html_e( 'The place database could not be set up.', 'hej-location' ); ?></strong></p>
			<p>
				<?php
				if ( Schema::is_ready() ) {
					esc_html_e( 'The base data (countries, regions and capitals) could not be loaded. Data that was there before stays in use.', 'hej-location' );
				} else {
					esc_html_e( 'The database tables could not be created, so places are not found by name. Maps, the current location and entering coordinates work. The database user needs the permissions CREATE, ALTER, DROP and INDEX; your host can check this.', 'hej-location' );
				}
				?>
			</p>
			<?php if ( '' !== $error ) : ?>
				<p>
					<?php esc_html_e( 'Message of the database:', 'hej-location' ); ?>
					<code><?php echo esc_html( $error ); ?></code>
				</p>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
				<?php wp_nonce_field( self::ACTION ); ?>
				<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Try again', 'hej-location' ); ?></button></p>
			</form>
		</div>
		<?php
	}

	/**
	 * Tries the setup once more and returns to the tab, which shows the result.
	 *
	 * @return void
	 */
	public function retry(): void {
		check_admin_referer( self::ACTION );

		if ( ! Access::can_manage() ) {
			wp_die( esc_html__( 'You are not allowed to change the place database.', 'hej-location' ), 403 );
		}

		if ( Engine::is_supported() ) {
			Upgrader::retry();
		}

		wp_safe_redirect( Settings_Page::url( 'database' ) );
		exit;
	}
}
