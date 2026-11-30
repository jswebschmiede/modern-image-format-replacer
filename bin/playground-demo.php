<?php
/**
 * Demo content for the local Playground site (composer playground).
 *
 * Runs as a runPHP step of blueprint.json. Playground keeps the site between
 * starts and runs the blueprint again, so the script exits when the demo page
 * already exists. Not part of the release zip.
 *
 * @package modern-image-format-replacer
 */

declare( strict_types=1 );

require_once '/wordpress/wp-load.php';

if ( get_page_by_path( 'modern-image-format-replacer-demo' ) instanceof WP_Post ) {
	return;
}

// The plugin may not be loaded yet, so the option name is a literal (see SettingsModel).
$modern_image_format_replacer_plugin = 'modern-image-format-replacer/modern-image-format-replacer.php';

if ( ! in_array( $modern_image_format_replacer_plugin, (array) get_option( 'active_plugins', array() ), true ) ) {
	$modern_image_format_replacer_activated = activate_plugin( $modern_image_format_replacer_plugin );

	if ( is_wp_error( $modern_image_format_replacer_activated ) ) {
		throw new RuntimeException( esc_html( $modern_image_format_replacer_activated->get_error_message() ) );
	}
}

update_option(
	'modern_image_format_replacer_settings',
	array(
		'greeting'   => 'Hello from the Playground',
		'intro'      => "Demo content created by bin/playground-demo.php.\nChange the output under Settings → modern-image-format-replacer.",
		'layout'     => 'grid',
		'order'      => 'date',
		'show_date'  => true,
		'post_types' => array( 'post' ),
	)
);

foreach ( array( 'First example', 'Second example', 'Third example' ) as $modern_image_format_replacer_index => $modern_image_format_replacer_title ) {
	$modern_image_format_replacer_post_id = wp_insert_post(
		array(
			'post_type'    => 'post',
			'post_title'   => $modern_image_format_replacer_title,
			'post_content' => 'Example entry created for the Playground demo.',
			'post_status'  => 'publish',
			'post_date'    => gmdate( 'Y-m-d H:i:s', time() - ( $modern_image_format_replacer_index + 1 ) * DAY_IN_SECONDS ),
		),
		true
	);

	if ( is_wp_error( $modern_image_format_replacer_post_id ) ) {
		throw new RuntimeException( esc_html( $modern_image_format_replacer_post_id->get_error_message() ) );
	}
}

wp_insert_post(
	array(
		'post_type'    => 'page',
		'post_name'    => 'modern-image-format-replacer-demo',
		'post_title'   => 'modern-image-format-replacer Demo',
		'post_content' => '<!-- wp:shortcode -->[modern_image_format_replacer count="10"]<!-- /wp:shortcode -->',
		'post_status'  => 'publish',
	)
);
