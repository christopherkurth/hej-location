<?php
/**
 * Cleanup tools in the tab "Advanced".
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Admin;

use HejChris\HejLocation\Cleanup\Cleanup_Job;

defined( 'ABSPATH' ) || exit;

/**
 * Three tools, each a dry run first: 0/0 Geodata, duplicated meta, caches.
 *
 * The script assets/js/cleanup.js drives them through hej-location/v1/cleanup/…; only
 * after a dry run that found something does "Clean up now" appear, and it
 * asks once more. Without JavaScript the box says that WP-CLI does the same.
 */
final class Cleanup_Section {

	/**
	 * Script handle.
	 *
	 * @var string
	 */
	private const string SCRIPT = 'hejlocation-cleanup';

	/**
	 * Enqueues the script (tab Advanced only).
	 *
	 * @return void
	 */
	public static function enqueue(): void {
		wp_enqueue_script(
			self::SCRIPT,
			HEJLOCATION_URL . 'assets/js/cleanup.js',
			array( 'wp-api-fetch', 'wp-i18n' ),
			HEJLOCATION_VERSION,
			array( 'in_footer' => true )
		);
		wp_set_script_translations( self::SCRIPT, 'hej-location', HEJLOCATION_PATH . 'languages' );
	}

	/**
	 * Renders the tools.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$tools = array(
			'null-island' => array(
				'title'       => __( 'Invalid 0/0 Geodata', 'hej-location' ),
				'description' => __( 'Removes Geodata (geo_*) at the coordinates 0/0 from posts of the enabled post types that have no HEJ Location location. Such data is a broken leftover of other apps and is never shown. Posts with a location of this plugin are not touched.', 'hej-location' ),
			),
			'duplicates'  => array(
				'title'       => __( 'Duplicated meta fields', 'hej-location' ),
				'description' => __( 'Reduces location fields that exist more than once on a post to one. Equal values are simply merged; for different visibility values the private one wins. Other different values are not changed, only listed.', 'hej-location' ),
			),
			'caches'      => array(
				'title'       => __( 'Caches', 'hej-location' ),
				'description' => __( 'Resets the cached maps, map points, statistics, place parts and the name of the current location. Nothing is lost: everything is rebuilt when it is needed next.', 'hej-location' ),
			),
		);
		?>
		<h2><?php esc_html_e( 'Clean up', 'hej-location' ); ?></h2>
		<p><?php esc_html_e( 'Each tool first runs a check that changes nothing and lists what it would do. Only then can you start the cleanup.', 'hej-location' ); ?></p>
		<div id="hej-location-cleanup" class="hej-location-cleanup" data-edit-url="<?php echo esc_url( admin_url( 'post.php?action=edit&post=' ) ); ?>" data-list-limit="<?php echo esc_attr( (string) Cleanup_Job::LIST_LIMIT ); ?>">
			<?php foreach ( $tools as $tool => $text ) : ?>
				<section class="hej-location-db-box hej-location-cleanup__tool" data-hej-tool="<?php echo esc_attr( $tool ); ?>" aria-labelledby="hej-location-cleanup-<?php echo esc_attr( $tool ); ?>">
					<h3 id="hej-location-cleanup-<?php echo esc_attr( $tool ); ?>"><?php echo esc_html( $text['title'] ); ?></h3>
					<p><?php echo esc_html( $text['description'] ); ?></p>
					<p class="hej-location-cleanup__actions">
						<button type="button" class="button" data-hej-action="check"><?php esc_html_e( 'Check (dry run)', 'hej-location' ); ?></button>
						<button type="button" class="button button-primary" data-hej-action="run" hidden><?php esc_html_e( 'Clean up now', 'hej-location' ); ?></button>
						<button type="button" class="button-link" data-hej-action="cancel" hidden><?php esc_html_e( 'Cancel', 'hej-location' ); ?></button>
					</p>
					<div class="hej-location-progress" data-hej-area="progress" hidden>
						<progress max="1" value="0"></progress>
					</div>
					<p role="status" aria-live="polite" data-hej-text="message"></p>
					<div data-hej-area="list"></div>
				</section>
			<?php endforeach; ?>
			<noscript>
				<p><?php esc_html_e( 'These tools need JavaScript. On the command line: wp hej-location cleanup null-island|duplicates|caches|all --dry-run', 'hej-location' ); ?></p>
			</noscript>
		</div>
		<?php
	}
}
