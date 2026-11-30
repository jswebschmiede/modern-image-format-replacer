<?php
/**
 * Compares two ways of replacing an attachment's file (docs/webp-uploads-analysis.md, "Runtime tests").
 *
 * A (naive) overwrites the attached file in place and is printed for reference only; its defects are expected.
 * B (clean) deletes every old file first and must leave the same layout as a fresh upload.
 *
 * @package modern-image-format-replacer
 */

declare( strict_types=1 );

namespace Jswebforge\ModernImageFormatReplacer\Tests\Playground;

require __DIR__ . '/bootstrap.php';

/**
 * Strategy A: write the new upload over the attached file, then regenerate.
 *
 * @param int    $id  Attachment ID.
 * @param string $new Absolute path of the new upload.
 */
function replace_naive( int $id, string $new ): void {
	$target = (string) get_attached_file( $id );
	copy( $new, $target );
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $target ) );
}

/**
 * Strategy B: delete all files of the attachment, store the new upload, regenerate.
 *
 * @param int    $id  Attachment ID.
 * @param string $new Absolute path of the new upload (JPEG).
 */
function replace_clean( int $id, string $new ): void {
	$meta     = wp_get_attachment_metadata( $id );
	$relative = (string) get_post_meta( $id, '_wp_attached_file', true );
	$attached = (string) get_attached_file( $id );
	$dir      = dirname( $attached );
	$base     = preg_replace( '/-scaled$/', '', pathinfo( $meta['original_image'] ?? $attached, PATHINFO_FILENAME ) );

	// Reads `sources` from the current metadata, so it runs before anything is replaced.
	webp_uploads_remove_sources_files( $id );
	wp_delete_attachment_files( $id, $meta, get_post_meta( $id, '_wp_attachment_backup_sizes', true ), $relative );
	wp_delete_file( $attached );

	$target = $dir . '/' . $base . '.jpg';
	copy( $new, $target );
	update_attached_file( $id, $target );
	wp_update_post(
		array(
			'ID'             => $id,
			'post_mime_type' => 'image/jpeg',
		)
	);
	delete_post_meta( $id, '_wp_attachment_backup_sizes' );
	delete_post_meta( $id, '_wp_attachment_backup_sources' );
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $target ) );
}

print_environment();

foreach ( array( false, true ) as $fallback ) {
	set_fallback( $fallback );
	$mode = $fallback ? 'fallback' : 'default';

	foreach ( array( 'naive', 'clean' ) as $strategy ) {
		$prefix = "{$strategy}-{$mode}";

		echo "\n===== {$prefix}: upload 1600x1200 =====\n";
		$id = upload( make_jpeg( "{$prefix}.jpg", 1600, 1200 ) );
		dump( $id, $prefix );

		echo "----- replace ({$strategy}) with 1200x900 -----\n";
		$new = make_jpeg( 'replacement.jpg', 1200, 900, 13 );
		'naive' === $strategy ? replace_naive( $id, $new ) : replace_clean( $id, $new );
		dump( $id, $prefix );

		if ( 'clean' !== $strategy ) {
			continue;
		}

		$meta     = wp_get_attachment_metadata( $id );
		$attached = (string) get_attached_file( $id );
		check( 1200 === $meta['width'] && 900 === $meta['height'], "{$prefix}: metadata has the new dimensions" );
		check( wp_basename( $attached ) !== ( $meta['original_image'] ?? '' ), "{$prefix}: original_image does not point to the attached file" );
		check( wp_get_image_mime( $attached ) === wp_check_filetype( $attached )['type'], "{$prefix}: attached file content matches its extension" );
		check( array() === orphans( $id, $prefix ), "{$prefix}: no orphans" );
	}
}

finish();
