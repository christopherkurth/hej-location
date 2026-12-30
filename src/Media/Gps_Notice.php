<?php
/**
 * GPS hint in the attachment details.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Media;

defined( 'ABSPATH' ) || exit;

/**
 * Shows "This image contains GPS data" in the media library and the media
 * modal. Display only: nothing is removed from the file.
 */
final class Gps_Notice {

	/**
	 * GPS service.
	 *
	 * @var Attachment_Gps
	 */
	private Attachment_Gps $gps;

	/**
	 * Creates the notice.
	 *
	 * @param Attachment_Gps $gps GPS service.
	 */
	public function __construct( Attachment_Gps $gps ) {
		$this->gps = $gps;
	}

	/**
	 * Registers the hook.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'attachment_fields_to_edit', array( $this, 'add_field' ), 10, 2 );
	}

	/**
	 * Adds the read-only field.
	 *
	 * Not typed: core passes the values of the filter.
	 *
	 * @param mixed $fields Form fields.
	 * @param mixed $post   Attachment.
	 * @return mixed
	 */
	public function add_field( $fields, $post ) {
		if ( ! is_array( $fields ) || ! $post instanceof \WP_Post || ! current_user_can( 'edit_post', $post->ID ) ) {
			return $fields;
		}

		if ( null === $this->gps->get( $post->ID ) ) {
			return $fields;
		}

		$fields['hejlocation_gps'] = array(
			'label' => __( 'Location', 'hej-location' ),
			'input' => 'html',
			'html'  => '<p class="hej-location-gps-notice">' . esc_html__( 'This image contains GPS data.', 'hej-location' ) . '</p>',
		);

		return $fields;
	}
}
