<?php
/**
 * Shared setup and helpers for Playground test scripts. Run scripts through run.sh.
 *
 * @package modern-image-format-replacer
 */

declare( strict_types=1 );

namespace Jswebforge\ModernImageFormatReplacer\Tests\Playground;

require '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/image.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';

if ( ! \defined( 'WEBP_UPLOADS_VERSION' ) ) {
	echo "ABORT: webp-uploads is not loaded. Run the script through tests/playground/run.sh.\n";
	exit( 1 );
}

update_option(
	'perflab_modern_image_format',
	\defined( 'MODERN_IMAGE_FORMAT_REPLACER_TEST_FORMAT' ) ? MODERN_IMAGE_FORMAT_REPLACER_TEST_FORMAT : 'webp'
);

/**
 * Number of failed checks.
 */
$GLOBALS['modern_image_format_replacer_test_failures'] = 0;

/**
 * Prints the test environment.
 */
function print_environment(): void {
	printf(
		"WP %s | PHP %s | webp-uploads %s | modern-image-format-replacer %s\n",
		get_bloginfo( 'version' ),
		PHP_VERSION,
		WEBP_UPLOADS_VERSION,
		is_plugin_active( 'modern-image-format-replacer/modern-image-format-replacer.php' ) ? 'active' : 'INACTIVE'
	);
	printf(
		"format option: %s | editor supports webp: %s, avif: %s\n",
		webp_uploads_get_image_output_format(),
		var_export( wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) ), true ),
		var_export( webp_uploads_mime_type_supported( 'image/avif' ), true )
	);
}

/**
 * Switches the JPEG fallback mode of webp-uploads.
 *
 * @param bool $enabled Whether to keep the upload's format next to the modern one.
 */
function set_fallback( bool $enabled ): void {
	update_option( 'perflab_generate_webp_and_jpeg', $enabled ? '1' : '0' );
	// Runs on plugins_loaded, before the option was changed here.
	webp_uploads_opt_in_extra_image_sizes();
}

/**
 * Creates a striped JPEG in the temp directory.
 *
 * @param string $name   File name.
 * @param int    $width  Width in pixels.
 * @param int    $height Height in pixels.
 * @param int    $seed   Changes the colors, so two images differ in content.
 * @return string Absolute path.
 */
function make_jpeg( string $name, int $width, int $height, int $seed = 7 ): string {
	$image = imagecreatetruecolor( $width, $height );
	for ( $x = 0; $x < $width; $x += 20 ) {
		$color = imagecolorallocate( $image, ( $x * $seed ) % 255, ( $x * 3 ) % 255, 120 );
		imagefilledrectangle( $image, $x, 0, $x + 10, $height, $color );
	}
	$path = get_temp_dir() . $name;
	imagejpeg( $image, $path, 90 );
	return $path;
}

/**
 * Creates a striped PNG in the temp directory.
 *
 * @param string $name   File name.
 * @param int    $width  Width in pixels.
 * @param int    $height Height in pixels.
 * @return string Absolute path.
 */
function make_png( string $name, int $width, int $height ): string {
	$image = imagecreatefromjpeg( make_jpeg( $name . '.tmp.jpg', $width, $height, 29 ) );
	$path  = get_temp_dir() . $name;
	imagepng( $image, $path );
	wp_delete_file( get_temp_dir() . $name . '.tmp.jpg' );
	return $path;
}

/**
 * Uploads a file the way the media library does (server side).
 *
 * @param string $path Absolute path; the file is moved into uploads.
 * @return int Attachment ID.
 */
function upload( string $path ): int {
	$id = media_handle_sideload(
		array(
			'name'     => wp_basename( $path ),
			'tmp_name' => $path,
		),
		0
	);
	if ( is_wp_error( $id ) ) {
		echo 'ABORT: upload failed: ' . $id->get_error_message() . "\n";
		exit( 1 );
	}
	return $id;
}

/**
 * Lists the file names the attachment's metadata refers to.
 *
 * @param int $id Attachment ID.
 * @return string[] File names.
 */
function referenced_files( int $id ): array {
	$meta  = wp_get_attachment_metadata( $id );
	$files = array( wp_basename( (string) get_post_meta( $id, '_wp_attached_file', true ) ) );
	if ( ! empty( $meta['original_image'] ) ) {
		$files[] = $meta['original_image'];
	}
	foreach ( $meta['sources'] ?? array() as $source ) {
		$files[] = $source['file'];
	}
	foreach ( $meta['sizes'] ?? array() as $size ) {
		$files[] = $size['file'];
		foreach ( $size['sources'] ?? array() as $source ) {
			$files[] = $source['file'];
		}
	}
	return array_values( array_unique( $files ) );
}

/**
 * Lists files in the attachment's directory that start with $prefix.
 *
 * @param int    $id     Attachment ID.
 * @param string $prefix File name prefix shared by all files of the attachment.
 * @return string[] File names.
 */
function files_on_disk( int $id, string $prefix ): array {
	$dir = dirname( (string) get_attached_file( $id ) );
	return array_map( 'wp_basename', glob( $dir . '/' . $prefix . '*' ) ?: array() );
}

/**
 * Lists files on disk that the metadata does not refer to.
 *
 * @param int    $id     Attachment ID.
 * @param string $prefix File name prefix shared by all files of the attachment.
 * @return string[] File names.
 */
function orphans( int $id, string $prefix ): array {
	return array_values( array_diff( files_on_disk( $id, $prefix ), referenced_files( $id ) ) );
}

/**
 * Prints post fields, metadata and files of an attachment. `*` marks orphans.
 *
 * @param int    $id     Attachment ID.
 * @param string $prefix File name prefix shared by all files of the attachment.
 */
function dump( int $id, string $prefix ): void {
	$meta = wp_get_attachment_metadata( $id );
	echo 'post_mime_type: ' . get_post_mime_type( $id ) . "\n";
	echo '_wp_attached_file: ' . get_post_meta( $id, '_wp_attached_file', true ) . "\n";
	printf(
		"metadata: file=%s original_image=%s size=%dx%d\n",
		$meta['file'] ?? '-',
		$meta['original_image'] ?? '-',
		$meta['width'] ?? 0,
		$meta['height'] ?? 0
	);
	echo 'sources: ' . wp_json_encode( array_map( static fn( $s ) => $s['file'], $meta['sources'] ?? array() ) ) . "\n";
	foreach ( $meta['sizes'] ?? array() as $name => $size ) {
		printf(
			"  %-14s %s sources=%s\n",
			$name,
			$size['file'],
			wp_json_encode( array_map( static fn( $s ) => $s['file'], $size['sources'] ?? array() ) )
		);
	}
	$dir     = dirname( (string) get_attached_file( $id ) );
	$orphans = orphans( $id, $prefix );
	echo "files (* = not referenced in metadata):\n";
	foreach ( files_on_disk( $id, $prefix ) as $file ) {
		printf(
			"  %s %s [%s] %d\n",
			in_array( $file, $orphans, true ) ? '*' : ' ',
			$file,
			wp_get_image_mime( $dir . '/' . $file ) ?: '?',
			filesize( $dir . '/' . $file )
		);
	}
}

/**
 * Records and prints one check.
 *
 * @param bool   $passed Result.
 * @param string $label  What was checked.
 */
function check( bool $passed, string $label ): void {
	echo ( $passed ? 'PASS ' : 'FAIL ' ) . $label . "\n";
	if ( ! $passed ) {
		++$GLOBALS['modern_image_format_replacer_test_failures'];
	}
}

/**
 * Prints the summary line. Scripts call this last.
 */
function finish(): void {
	$failures = $GLOBALS['modern_image_format_replacer_test_failures'];
	echo "\n" . ( 0 === $failures ? 'RESULT: all checks passed' : "RESULT: {$failures} check(s) failed" ) . "\n";
}
