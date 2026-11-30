<?php
/**
 * Checks the plugin's ImageReplacer and the REST route's guards.
 *
 * The upload itself (wp_handle_upload) needs a real HTTP upload and is not covered here.
 *
 * @package modern-image-format-replacer
 */

declare( strict_types=1 );

namespace Jswebforge\ModernImageFormatReplacer\Tests\Playground;

use Jswebforge\ModernImageFormatReplacer\Services\ImageReplacer;

require __DIR__ . '/bootstrap.php';

/**
 * Moves a new file into the attachment's directory, as the REST route does via wp_handle_upload().
 *
 * @param int    $id   Attachment ID.
 * @param string $path Absolute path of the new file.
 * @return string Absolute path of the staged file.
 */
function stage( int $id, string $path ): string {
	$dir    = dirname( (string) get_attached_file( $id ) );
	$target = $dir . '/' . wp_unique_filename( $dir, wp_basename( $path ) );
	rename( $path, $target );
	return $target;
}

/**
 * Uploads, replaces and checks the parts every scenario shares.
 *
 * @param string $prefix   Name of the upload without extension.
 * @param int[]  $size     Width and height of the upload.
 * @param string $incoming Absolute path of the replacement (named differently).
 * @return array{0: int, 1: array<string, mixed>} Attachment ID and new metadata.
 */
function run_scenario( string $prefix, array $size, string $incoming ): array {
	echo "\n===== {$prefix} =====\n";
	$id = upload( make_jpeg( "{$prefix}.jpg", $size[0], $size[1] ) );
	update_post_meta( $id, '_wp_attachment_image_alt', 'Alt text' );
	$before = get_post( $id );
	dump( $id, $prefix );

	$staged = stage( $id, $incoming );
	echo '----- replace with ' . wp_basename( $staged ) . " -----\n";
	$result = ( new ImageReplacer() )->replace( $id, $staged );
	dump( $id, $prefix );

	$after = get_post( $id );
	check( true === $result, "{$prefix}: replace() returns true" . ( is_wp_error( $result ) ? ' (' . $result->get_error_message() . ')' : '' ) );
	check( $before->post_title === $after->post_title && $before->post_date === $after->post_date && $before->post_author === $after->post_author, "{$prefix}: title, date and author unchanged" );
	check( 'Alt text' === get_post_meta( $id, '_wp_attachment_image_alt', true ), "{$prefix}: alt text unchanged" );
	check( ! file_exists( $staged ), "{$prefix}: staged upload was moved" );
	check( array() === glob( dirname( $staged ) . '/incoming*' ), "{$prefix}: no incoming* files left" );
	check( array() === orphans( $id, $prefix ), "{$prefix}: no orphans" );

	$meta = wp_get_attachment_metadata( $id );
	foreach ( referenced_files( $id ) as $file ) {
		if ( ! file_exists( dirname( (string) get_attached_file( $id ) ) . '/' . $file ) ) {
			check( false, "{$prefix}: referenced file {$file} exists" );
		}
	}

	return array( $id, $meta );
}

print_environment();

set_fallback( false );
$modern = substr( webp_uploads_get_upload_image_mime_transforms()['image/jpeg'][0], 6 );

// Default mode, same format, different upload name.
[ $id, $meta ] = run_scenario( 'svc-default', array( 1600, 1200 ), make_jpeg( 'incoming-photo.jpg', 1200, 900, 13 ) );
check( "svc-default.{$modern}" === wp_basename( $meta['file'] ), "svc-default: attached file keeps the name svc-default.{$modern}" );
check( 'svc-default.jpg' === ( $meta['original_image'] ?? '' ), 'svc-default: original_image keeps the name svc-default.jpg' );
check( 1200 === $meta['width'] && 900 === $meta['height'], 'svc-default: new dimensions' );
check( array( "image/{$modern}" ) === array_keys( $meta['sources'] ?? array() ), 'svc-default: sources hold only the modern format' );

// Default mode, format change JPEG -> PNG.
[ $id, $meta ] = run_scenario( 'svc-png', array( 1600, 1200 ), make_png( 'incoming-graphic.png', 1200, 900 ) );
check( 'image/png' === get_post_mime_type( $id ), 'svc-png: post_mime_type is image/png' );
check( 'svc-png.png' === ( $meta['original_image'] ?? '' ), 'svc-png: original_image is svc-png.png' );
check( "svc-png.{$modern}" === wp_basename( $meta['file'] ), "svc-png: attached file is svc-png.{$modern}" );

// Big image replaced by a small one: -scaled disappears.
[ $id, $meta ] = run_scenario( 'svc-shrink', array( 3000, 2000 ), make_jpeg( 'incoming-small.jpg', 1200, 900, 13 ) );
check( "svc-shrink.{$modern}" === wp_basename( $meta['file'] ), "svc-shrink: attached file is svc-shrink.{$modern}" );

// Small image replaced by a big one: -scaled appears, base name stays.
[ $id, $meta ] = run_scenario( 'svc-grow', array( 1200, 900 ), make_jpeg( 'incoming-big.jpg', 3000, 2000, 13 ) );
check( "svc-grow-scaled.{$modern}" === wp_basename( $meta['file'] ), "svc-grow: attached file is svc-grow-scaled.{$modern}" );
check( 'svc-grow.jpg' === ( $meta['original_image'] ?? '' ), 'svc-grow: original_image is svc-grow.jpg' );

// Invalid replacement: nothing changes.
echo "\n===== svc-invalid =====\n";
$id     = upload( make_jpeg( 'svc-invalid.jpg', 1600, 1200 ) );
$before = wp_get_attachment_metadata( $id );
$text   = get_temp_dir() . 'incoming-text.jpg';
file_put_contents( $text, 'not an image' );
$staged = stage( $id, $text );
$result = ( new ImageReplacer() )->replace( $id, $staged );
check( is_wp_error( $result ) && 'modern_image_format_replacer_unsupported_type' === $result->get_error_code(), 'svc-invalid: non-image is rejected' );
check( $before === wp_get_attachment_metadata( $id ), 'svc-invalid: metadata unchanged' );
check( array() === orphans( $id, 'svc-invalid' ) && file_exists( (string) get_attached_file( $id ) ), 'svc-invalid: files unchanged' );
wp_delete_file( $staged );

// Fallback mode.
set_fallback( true );
[ $id, $meta ] = run_scenario( 'svc-fallback', array( 1600, 1200 ), make_jpeg( 'incoming-fallback.jpg', 1200, 900, 13 ) );
check( 'svc-fallback.jpg' === wp_basename( $meta['file'] ), 'svc-fallback: attached file is svc-fallback.jpg' );
check( "svc-fallback-jpg.{$modern}" === ( $meta['sources'][ "image/{$modern}" ]['file'] ?? '' ), "svc-fallback: modern copy is svc-fallback-jpg.{$modern}" );

// REST route guards.
echo "\n===== REST =====\n";
$route = "/modern-image-format-replacer/v1/attachments/{$id}/replace";

$subscriber = wp_create_user( 'svc-subscriber', wp_generate_password(), 'svc-subscriber@example.org' );
wp_set_current_user( $subscriber );
$response = rest_do_request( new \WP_REST_Request( 'POST', $route ) );
check( 403 === $response->get_status(), 'REST: subscriber gets 403 (got ' . $response->get_status() . ')' );

wp_set_current_user( 1 );
$response = rest_do_request( new \WP_REST_Request( 'POST', $route ) );
check( 400 === $response->get_status() && 'modern_image_format_replacer_no_file' === ( $response->get_data()['code'] ?? '' ), 'REST: missing file gets 400 (got ' . $response->get_status() . ')' );

$response = rest_do_request( new \WP_REST_Request( 'POST', '/modern-image-format-replacer/v1/attachments/999999/replace' ) );
check( 403 === $response->get_status(), 'REST: unknown attachment gets 403 (got ' . $response->get_status() . ')' );

finish();
