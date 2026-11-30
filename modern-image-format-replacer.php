<?php
/**
 * Plugin Name: modern-image-format-replacer
 * Description: modern-image-format-replacer
 * Version: 0.1.0
 * Requires at least: 7.0
 * Requires PHP: 8.3
 * Author: jswebforge
 * Author URI: https://jswebforge.de
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: modern-image-format-replacer
 * Domain Path: /languages
 * Update URI: https://github.com/jswebschmiede/modern-image-format-replacer
 *
 * @package modern-image-format-replacer
 */

declare( strict_types=1 );

\defined( 'ABSPATH' ) || exit;

define( 'MODERN_IMAGE_FORMAT_REPLACER_PLUGIN_FILE', __FILE__ );

$modern_image_format_replacer_headers = get_file_data(
	__FILE__,
	array(
		'Version' => 'Version',
	),
	'plugin'
);

define( 'MODERN_IMAGE_FORMAT_REPLACER_PLUGIN_VERSION', $modern_image_format_replacer_headers['Version'] );

unset( $modern_image_format_replacer_headers );

use Jswebforge\ModernImageFormatReplacer\Common\Lifecycle;
use Jswebforge\ModernImageFormatReplacer\Common\Plugin;

$modern_image_format_replacer_autoload = plugin_dir_path( __FILE__ ) . 'vendor/autoload.php';

if ( ! file_exists( $modern_image_format_replacer_autoload ) ) {
	add_action(
		'admin_notices',
		static function (): void {
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}

			echo '<div class="notice notice-error"><p><strong>modern-image-format-replacer:</strong> ';
			echo esc_html__( 'Run composer install in the plugin directory to generate the autoloader.', 'modern-image-format-replacer' );
			echo '</p></div>';
		}
	);
	return;
}

require_once $modern_image_format_replacer_autoload;

unset( $modern_image_format_replacer_autoload );

register_activation_hook( __FILE__, array( Lifecycle::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( Lifecycle::class, 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function (): void {
		Plugin::get_instance()->run();
	}
);
