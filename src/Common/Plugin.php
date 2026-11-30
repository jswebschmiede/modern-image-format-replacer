<?php
/**
 * Plugin bootstrap.
 *
 * @package modern-image-format-replacer
 */

declare( strict_types=1 );

namespace Jswebforge\ModernImageFormatReplacer\Common;

use Jswebforge\ModernImageFormatReplacer\Controllers\MediaScreenController;
use Jswebforge\ModernImageFormatReplacer\Controllers\ReplaceController;
use Jswebforge\ModernImageFormatReplacer\Controllers\SettingsController;

\defined( 'ABSPATH' ) || exit;

/**
 * Wires all services into WordPress.
 */
class Plugin {
	/**
	 * Plugin text domain.
	 */
	public const string TEXT_DOMAIN = 'modern-image-format-replacer';

	/**
	 * Single instance.
	 */
	private static ?self $instance = null;

	/**
	 * Prevents direct instantiation.
	 */
	private function __construct() {
	}

	/**
	 * Prevents cloning.
	 *
	 * @return void
	 */
	private function __clone(): void {
	}

	/**
	 * Prevents unserializing.
	 *
	 * @throws \Exception Always.
	 * @return void
	 */
	public function __wakeup(): void {
		throw new \Exception( 'Cannot unserialize singleton' );
	}

	/**
	 * Returns the single instance.
	 *
	 * @return self
	 */
	public static function get_instance(): self {
		self::$instance ??= new self();

		return self::$instance;
	}

	/**
	 * Registers the text domain and all services.
	 *
	 * @return void
	 */
	public function run(): void {
		add_action( 'init', array( $this, 'load_textdomain' ), 0 );

		foreach ( $this->get_services() as $service ) {
			$service->init();
		}
	}

	/**
	 * Loads translations. Hooked to init because WordPress 6.7+ warns about earlier loading.
	 *
	 * @return void
	 */
	public function load_textdomain(): void {
		load_plugin_textdomain(
			self::TEXT_DOMAIN,
			false,
			dirname( plugin_basename( MODERN_IMAGE_FORMAT_REPLACER_PLUGIN_FILE ) ) . '/languages'
		);
	}

	/**
	 * Whether Modern Image Formats (webp-uploads) is loaded. The replace feature depends on it.
	 *
	 * @return bool
	 */
	public static function is_webp_uploads_active(): bool {
		return \defined( 'WEBP_UPLOADS_VERSION' );
	}

	/**
	 * Returns the services for the current request.
	 *
	 * Add new services here. Admin-only services go into the is_admin() branch.
	 *
	 * @return Hookable[]
	 */
	private function get_services(): array {
		$services = array(
			// Runs outside of is_admin() because update checks also run via cron.
			new Updater(),
			new Assets(),
		);

		// REST requests are not is_admin().
		if ( self::is_webp_uploads_active() ) {
			$services[] = new ReplaceController();
		}

		if ( is_admin() ) {
			$services[] = new SettingsController();

			if ( self::is_webp_uploads_active() ) {
				$services[] = new MediaScreenController();
			}
		}

		return $services;
	}
}
