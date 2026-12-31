<?php
/**
 * Admin notice: JS build missing.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Admin;

use HejChris\HejLocation\Editor\Build;
use HejChris\HejLocation\Settings\Settings_Page;

defined( 'ABSPATH' ) || exit;

/**
 * Tells developers that build/ is missing.
 *
 * The release ZIP always contains build/, so only a checkout can lack it:
 * the notice appears only with WP_DEBUG or when the plugin runs from Git,
 * and only for users who manage the site. Editor panels and blocks are
 * then left out (Editor\Build) instead of failing.
 */
final class Build_Notice {

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_notices', array( $this, 'render' ) );
	}

	/**
	 * Renders the notice.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! self::is_development() || ! current_user_can( Settings_Page::CAPABILITY ) ) {
			return;
		}

		$missing = Build::missing();

		if ( array() === $missing ) {
			return;
		}
		?>
		<div class="notice notice-warning">
			<p>
				<?php
				printf(
					/* translators: 1: command, 2: list of entry points */
					esc_html__( 'HEJ Location: build missing – run %1$s. Without it, these scripts are not loaded: %2$s.', 'hej-location' ),
					'<code>npm run build</code>',
					esc_html( implode( ', ', $missing ) )
				);
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Whether this is a development install.
	 *
	 * @return bool
	 */
	private static function is_development(): bool {
		// .git is a file in a worktree, a directory otherwise.
		return ( defined( 'WP_DEBUG' ) && WP_DEBUG ) || file_exists( HEJLOCATION_PATH . '.git' );
	}
}
