<?php
/**
 * "Replace file" buttons on the media list view and the attachment edit screen.
 *
 * @package modern-image-format-replacer
 */

declare( strict_types=1 );

namespace Jswebforge\ModernImageFormatReplacer\Controllers;

use Jswebforge\ModernImageFormatReplacer\Common\Hookable;

\defined( 'ABSPATH' ) || exit;

/**
 * Renders the buttons; assets/js/media-replace.js handles clicks on [data-mifr-replace].
 *
 * The media modal and the media library grid get their button from the script itself.
 */
class MediaScreenController implements Hookable {
	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public function init(): void {
		add_filter( 'media_row_actions', array( $this, 'add_row_action' ), 10, 2 );
		// Priority 11: after core's file details (attachment_submitbox_metadata() at 10).
		add_action( 'attachment_submitbox_misc_actions', array( $this, 'render_submitbox_button' ), 11 );
	}

	/**
	 * Adds "Replace file" after "Edit" in the media list view.
	 *
	 * @param array<string, string> $actions Row actions.
	 * @param \WP_Post              $post    Attachment.
	 * @return array<string, string>
	 */
	public function add_row_action( array $actions, \WP_Post $post ): array {
		if ( ! self::can_replace( $post ) ) {
			return $actions;
		}

		$button   = array( 'modern_image_format_replacer_replace' => self::get_button( $post, 'mifr:no-underline!' ) );
		$position = array_search( 'edit', array_keys( $actions ), true );

		if ( false === $position ) {
			return $actions + $button;
		}

		return array_slice( $actions, 0, $position + 1, true ) + $button + array_slice( $actions, $position + 1, null, true );
	}

	/**
	 * Prints "Replace file" in the Save box of the attachment edit screen.
	 *
	 * @param \WP_Post $post Attachment.
	 * @return void
	 */
	public function render_submitbox_button( \WP_Post $post ): void {
		if ( ! self::can_replace( $post ) ) {
			return;
		}

		echo '<div class="misc-pub-section misc-pub-mifr-replace">' . self::get_button( $post, '' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in get_button().
	}

	/**
	 * Whether the current user may replace the attachment's file.
	 *
	 * @param \WP_Post $post Attachment.
	 * @return bool
	 */
	private static function can_replace( \WP_Post $post ): bool {
		return wp_attachment_is_image( $post ) && current_user_can( 'upload_files' ) && current_user_can( 'edit_post', $post->ID );
	}

	/**
	 * Returns the button markup.
	 *
	 * @param \WP_Post $post    Attachment.
	 * @param string   $classes Extra CSS classes.
	 * @return string
	 */
	private static function get_button( \WP_Post $post, string $classes ): string {
		return sprintf(
			'<button type="button" class="%1$s" data-mifr-replace="%2$d" data-mifr-filename="%3$s">%4$s</button>',
			esc_attr( trim( 'button-link mifr-replace-file ' . $classes ) ),
			$post->ID,
			esc_attr( wp_basename( (string) get_attached_file( $post->ID ) ) ),
			esc_html__( 'Replace file', 'modern-image-format-replacer' )
		);
	}
}
