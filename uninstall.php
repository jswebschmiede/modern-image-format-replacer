<?php
/**
 * Removes plugin data on uninstall.
 *
 * Runs without the plugin autoloader, so names are literals. On multisite the
 * data is removed from every site in the network.
 *
 * @package modern-image-format-replacer
 */

declare( strict_types=1 );

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	die;
}

$modern_image_format_replacer_delete_data = static function (): void {
	delete_transient( 'modern_image_format_replacer_latest_release' );
};

if ( ! is_multisite() ) {
	$modern_image_format_replacer_delete_data();
	return;
}

$modern_image_format_replacer_site_ids = get_sites(
	array(
		'fields' => 'ids',
		'number' => 0,
	)
);

foreach ( $modern_image_format_replacer_site_ids as $modern_image_format_replacer_site_id ) {
	switch_to_blog( (int) $modern_image_format_replacer_site_id );
	$modern_image_format_replacer_delete_data();
	restore_current_blog();
}
