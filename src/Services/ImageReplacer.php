<?php
/**
 * Replaces the file of an image attachment in place.
 *
 * @package modern-image-format-replacer
 */

declare( strict_types=1 );

namespace Jswebforge\ModernImageFormatReplacer\Services;

\defined( 'ABSPATH' ) || exit;

/**
 * Swaps the files of an image attachment and lets core and webp-uploads rebuild them.
 *
 * Keeps the attachment ID, its post fields (title, caption, alt text, date, author)
 * and the base file name. See docs/webp-uploads-analysis.md, option B.
 */
class ImageReplacer {
	/**
	 * MIME types a replacement may have. Core generates sub-sizes for all of them.
	 */
	public const array SUPPORTED_MIME_TYPES = array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif' );

	/**
	 * Replaces the files of an image attachment with a new image.
	 *
	 * Deletes every file of the attachment (original, scaled, sub-sizes, webp-uploads
	 * sources, image editor backups), moves the new image to {old base name}.{new extension}
	 * in the attachment's directory and regenerates the metadata. webp-uploads creates its
	 * modern format files during the regeneration.
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param string $new_file      Absolute path of the new image inside the uploads directory.
	 *                              Moved on success, left in place on error.
	 * @return true|\WP_Error
	 */
	public function replace( int $attachment_id, string $new_file ): true|\WP_Error {
		if ( 'attachment' !== get_post_type( $attachment_id ) || ! wp_attachment_is_image( $attachment_id ) ) {
			return new \WP_Error( 'modern_image_format_replacer_not_an_image', __( 'The attachment is not an image.', 'modern-image-format-replacer' ) );
		}

		$attached = get_attached_file( $attachment_id, true );

		if ( ! is_string( $attached ) || '' === $attached ) {
			return new \WP_Error( 'modern_image_format_replacer_no_file', __( 'The attachment has no file.', 'modern-image-format-replacer' ) );
		}

		$mime_type = is_readable( $new_file ) ? wp_get_image_mime( $new_file ) : false;

		if ( ! in_array( $mime_type, self::SUPPORTED_MIME_TYPES, true ) ) {
			return new \WP_Error( 'modern_image_format_replacer_unsupported_type', __( 'The new file must be a JPEG, PNG, GIF, WebP or AVIF image.', 'modern-image-format-replacer' ) );
		}

		$metadata  = wp_get_attachment_metadata( $attachment_id );
		$metadata  = is_array( $metadata ) ? $metadata : array();
		$directory = dirname( $attached );
		$base_name = self::get_base_name( $metadata, $attached );
		$extension = wp_get_default_extension_for_mime_type( $mime_type );

		$this->delete_files( $attachment_id, $metadata, $attached );

		$target = $directory . '/' . $base_name . '.' . $extension;

		if ( $target !== $new_file ) {
			// Another attachment can own the name, e.g. after a format change.
			if ( file_exists( $target ) ) {
				$target = $directory . '/' . wp_unique_filename( $directory, $base_name . '.' . $extension );
			}

			if ( ! rename( $new_file, $target ) ) {
				return new \WP_Error( 'modern_image_format_replacer_move_failed', __( 'The new file could not be moved into place.', 'modern-image-format-replacer' ) );
			}
		}

		update_attached_file( $attachment_id, $target );

		$updated = wp_update_post(
			array(
				'ID'             => $attachment_id,
				'post_mime_type' => $mime_type,
			),
			true
		);

		if ( is_wp_error( $updated ) ) {
			return $updated;
		}

		// The image editor history refers to the deleted files.
		delete_post_meta( $attachment_id, '_wp_attachment_backup_sizes' );
		delete_post_meta( $attachment_id, '_wp_attachment_backup_sources' );

		$new_metadata = wp_generate_attachment_metadata( $attachment_id, $target );

		if ( ! is_array( $new_metadata ) || array() === $new_metadata ) {
			return new \WP_Error( 'modern_image_format_replacer_metadata_failed', __( 'The image sizes could not be generated.', 'modern-image-format-replacer' ) );
		}

		wp_update_attachment_metadata( $attachment_id, $new_metadata );

		/**
		 * Fires after the file of an image attachment was replaced.
		 *
		 * @param int   $attachment_id Attachment ID.
		 * @param array $old_metadata  Attachment metadata before the replacement.
		 */
		do_action( 'modern_image_format_replacer_replaced', $attachment_id, $metadata );

		return true;
	}

	/**
	 * Returns the file name without extension the replacement is stored under.
	 *
	 * Uses the uploaded original (original_image) when core or webp-uploads created a
	 * derived full size, and strips suffixes core appends: -scaled and -rotated
	 * (big image handling) and -e{13 digits} (image editor).
	 *
	 * @param array<string, mixed> $metadata Attachment metadata.
	 * @param string               $attached Absolute path of the attached file.
	 * @return string
	 */
	public static function get_base_name( array $metadata, string $attached ): string {
		$source = is_string( $metadata['original_image'] ?? null ) && '' !== $metadata['original_image'] ? $metadata['original_image'] : $attached;

		return (string) preg_replace( '/(?:-(?:scaled|rotated|e\d{13}))+$/', '', pathinfo( $source, PATHINFO_FILENAME ) );
	}

	/**
	 * Deletes every file of the attachment, the attached file included.
	 *
	 * @param int                  $attachment_id Attachment ID.
	 * @param array<string, mixed> $metadata      Current attachment metadata.
	 * @param string               $attached      Absolute path of the attached file.
	 * @return void
	 */
	private function delete_files( int $attachment_id, array $metadata, string $attached ): void {
		// Reads `sources` from the stored metadata, so it runs before anything changes.
		if ( function_exists( 'webp_uploads_remove_sources_files' ) ) {
			webp_uploads_remove_sources_files( $attachment_id );
		}

		$backup_sizes = get_post_meta( $attachment_id, '_wp_attachment_backup_sizes', true );

		wp_delete_attachment_files( $attachment_id, $metadata, is_array( $backup_sizes ) ? $backup_sizes : array(), $attached );
	}
}
