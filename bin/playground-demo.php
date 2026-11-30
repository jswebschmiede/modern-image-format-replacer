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

// The plugin may not be loaded yet, so names are literals (see PostTypeController and SettingsModel).
$modern_image_format_replacer_post_type = 'mifr_example';
$modern_image_format_replacer_taxonomy  = 'mifr_example_type';

// On the first start the plugin is mounted but not active yet. Activating it runs
// Lifecycle::activate(), which registers the post type, taxonomy and meta.
if ( ! post_type_exists( $modern_image_format_replacer_post_type ) ) {
	$modern_image_format_replacer_activated = activate_plugin( 'modern-image-format-replacer/modern-image-format-replacer.php' );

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
		'post_types' => array( 'post', $modern_image_format_replacer_post_type ),
	)
);

$modern_image_format_replacer_term = term_exists( 'Demo', $modern_image_format_replacer_taxonomy );
if ( ! is_array( $modern_image_format_replacer_term ) ) {
	$modern_image_format_replacer_term = wp_insert_term( 'Demo', $modern_image_format_replacer_taxonomy );
}

foreach ( array( 'First example', 'Second example', 'Third example' ) as $modern_image_format_replacer_index => $modern_image_format_replacer_title ) {
	$modern_image_format_replacer_post_id = wp_insert_post(
		array(
			'post_type'    => $modern_image_format_replacer_post_type,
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

	if ( is_array( $modern_image_format_replacer_term ) ) {
		wp_set_object_terms( $modern_image_format_replacer_post_id, (int) $modern_image_format_replacer_term['term_id'], $modern_image_format_replacer_taxonomy );
	}

	if ( 0 === $modern_image_format_replacer_index ) {
		update_post_meta( $modern_image_format_replacer_post_id, '_modern_image_format_replacer_featured', true );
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

flush_rewrite_rules();
