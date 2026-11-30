<?php
/**
 * Activates the plugin on the local Playground site (composer playground).
 *
 * Runs as a runPHP step of blueprint.json. Playground keeps the site between
 * starts and runs the blueprint again, so the script exits when the plugin is
 * already active. Not part of the release zip.
 *
 * @package modern-image-format-replacer
 */

declare( strict_types=1 );

require_once '/wordpress/wp-load.php';

$modern_image_format_replacer_plugin = 'modern-image-format-replacer/modern-image-format-replacer.php';

if ( in_array( $modern_image_format_replacer_plugin, (array) get_option( 'active_plugins', array() ), true ) ) {
	return;
}

$modern_image_format_replacer_activated = activate_plugin( $modern_image_format_replacer_plugin );

if ( is_wp_error( $modern_image_format_replacer_activated ) ) {
	throw new RuntimeException( esc_html( $modern_image_format_replacer_activated->get_error_message() ) );
}
