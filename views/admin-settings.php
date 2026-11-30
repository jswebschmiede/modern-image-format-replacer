<?php
/**
 * Settings page wrapper.
 *
 * @package modern-image-format-replacer
 */

declare( strict_types=1 );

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
</div>
