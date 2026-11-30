<?php
/**
 * Removes plugin data on uninstall.
 *
 * Runs without the plugin autoloader, so the option name is a literal
 * (SettingsModel::OPTION_NAME). All settings share this one option, so new
 * settings need no change here. On multisite the data is removed from every
 * site in the network. Posts of the example post type are kept.
 *
 * @package modern-image-format-replacer
 */

declare( strict_types=1 );

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	die;
}

$modern_image_format_replacer_delete_data = static function (): void {
	delete_option( 'modern_image_format_replacer_settings' );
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
