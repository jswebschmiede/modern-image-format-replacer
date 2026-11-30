<?php
/**
 * Contract for classes that register WordPress hooks.
 *
 * @package modern-image-format-replacer
 */

declare( strict_types=1 );

namespace Jswebforge\ModernImageFormatReplacer\Common;

\defined( 'ABSPATH' ) || exit;

/**
 * A service that wires itself into WordPress through actions and filters.
 */
interface Hookable {
	/**
	 * Registers the service's actions and filters. Must not do any other work.
	 *
	 * @return void
	 */
	public function init(): void;
}
