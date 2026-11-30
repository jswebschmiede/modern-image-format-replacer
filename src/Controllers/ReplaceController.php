<?php
/**
 * REST route that replaces the file of an image attachment.
 *
 * @package modern-image-format-replacer
 */

declare( strict_types=1 );

namespace Jswebforge\ModernImageFormatReplacer\Controllers;

use Jswebforge\ModernImageFormatReplacer\Common\Hookable;
use Jswebforge\ModernImageFormatReplacer\Services\ContentUrlUpdater;
use Jswebforge\ModernImageFormatReplacer\Services\ImageReplacer;

\defined( 'ABSPATH' ) || exit;

/**
 * POST /modern-image-format-replacer/v1/attachments/{id}/replace with a multipart field `file`.
 *
 * Responds with `attachment` (wp_prepare_attachment_for_js(), for the media modal) and
 * `updated_posts` (number of posts whose content now points to the new files).
 */
class ReplaceController implements Hookable {
	/**
	 * REST namespace.
	 */
	public const string REST_NAMESPACE = 'modern-image-format-replacer/v1';

	/**
	 * Constructor.
	 *
	 * @param ImageReplacer     $replacer Replaces the files.
	 * @param ContentUrlUpdater $content  Updates URLs in post content.
	 */
	public function __construct(
		private readonly ImageReplacer $replacer = new ImageReplacer(),
		private readonly ContentUrlUpdater $content = new ContentUrlUpdater()
	) {
	}

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Registers the replace route.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::REST_NAMESPACE,
			'/attachments/(?P<id>\d+)/replace',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'replace' ),
				'permission_callback' => array( $this, 'can_replace' ),
				'args'                => array(
					'id' => array(
						'type'     => 'integer',
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * Allows users who can upload files and edit the attachment.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	public function can_replace( \WP_REST_Request $request ): true|\WP_Error {
		$attachment_id = (int) $request['id'];

		if ( current_user_can( 'upload_files' ) && current_user_can( 'edit_post', $attachment_id ) ) {
			return true;
		}

		return new \WP_Error(
			'rest_forbidden',
			__( 'Sorry, you are not allowed to replace this file.', 'modern-image-format-replacer' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}

	/**
	 * Stores the upload next to the attachment and replaces its files.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function replace( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$attachment_id = (int) $request['id'];

		if ( 'attachment' !== get_post_type( $attachment_id ) || ! wp_attachment_is_image( $attachment_id ) ) {
			return new \WP_Error(
				'modern_image_format_replacer_not_an_image',
				__( 'The attachment is not an image.', 'modern-image-format-replacer' ),
				array( 'status' => 404 )
			);
		}

		$files = $request->get_file_params();

		if ( ! isset( $files['file'] ) || ! is_array( $files['file'] ) ) {
			return new \WP_Error(
				'modern_image_format_replacer_no_file',
				__( 'No file was uploaded.', 'modern-image-format-replacer' ),
				array( 'status' => 400 )
			);
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		// Store the upload in the attachment's year/month folder, so the final move stays in one directory.
		$relative = (string) get_post_meta( $attachment_id, '_wp_attached_file', true );
		$time     = preg_match( '#^\d{4}/\d{2}$#', dirname( $relative ) ) ? dirname( $relative ) : null;
		$uploaded = wp_handle_upload( $files['file'], array( 'test_form' => false ), $time );

		if ( isset( $uploaded['error'] ) ) {
			return new \WP_Error( 'modern_image_format_replacer_upload_failed', $uploaded['error'], array( 'status' => 400 ) );
		}

		$old_metadata = wp_get_attachment_metadata( $attachment_id );
		$result       = $this->replacer->replace( $attachment_id, $uploaded['file'] );

		if ( is_wp_error( $result ) ) {
			if ( file_exists( $uploaded['file'] ) ) {
				wp_delete_file( $uploaded['file'] );
			}

			$result->add_data( array( 'status' => 'modern_image_format_replacer_unsupported_type' === $result->get_error_code() ? 400 : 500 ) );

			return $result;
		}

		$new_metadata = wp_get_attachment_metadata( $attachment_id );

		return rest_ensure_response(
			array(
				'attachment'    => wp_prepare_attachment_for_js( $attachment_id ),
				'updated_posts' => is_array( $old_metadata ) && is_array( $new_metadata ) ? $this->content->update_posts( $old_metadata, $new_metadata ) : 0,
			)
		);
	}
}
