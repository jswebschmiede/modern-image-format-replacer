<?php
/**
 * Settings page wrapper.
 *
 * @package modern-image-format-replacer
 */

declare( strict_types=1 );

use Jswebforge\ModernImageFormatReplacer\Controllers\ShortcodeController;
use Jswebforge\ModernImageFormatReplacer\Models\SettingsModel;

\defined( 'ABSPATH' ) || exit;
?>
<div class="wrap">
	<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
	<form action="options.php" method="post">
		<?php
		settings_fields( SettingsModel::OPTION_NAME );
		do_settings_sections( SettingsModel::MENU_SLUG );
		submit_button();
		?>
	</form>

	<aside class="mifr:mt-8 mifr:max-w-2xl mifr:rounded-md mifr:border mifr:border-slate-300 mifr:bg-white mifr:p-4">
		<h2 class="mifr:mt-0"><?php esc_html_e( 'Usage', 'modern-image-format-replacer' ); ?></h2>
		<p><?php esc_html_e( 'Add the shortcode to any post or page. The optional count attribute limits the number of entries (1–20).', 'modern-image-format-replacer' ); ?></p>
		<code class="mifr:inline-block mifr:rounded mifr:px-2 mifr:py-1">[<?php echo esc_html( ShortcodeController::TAG ); ?> count="5"]</code>
	</aside>
</div>
