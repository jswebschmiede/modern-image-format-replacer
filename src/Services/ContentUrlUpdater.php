<?php
/**
 * Points image URLs in post content to the files of a replaced attachment.
 *
 * @package modern-image-format-replacer
 */

declare( strict_types=1 );

namespace Jswebforge\ModernImageFormatReplacer\Services;

\defined( 'ABSPATH' ) || exit;

/**
 * Rewrites URLs of deleted files to the file of the same size after a replacement.
 *
 * Sub-size file names contain the pixel size, so they change when the new image has
 * other dimensions. Content stores those URLs as text (img src, links, block attributes).
 */
class ContentUrlUpdater {
	/**
	 * Updates post_content of every post that refers to a file of the old metadata.
	 *
	 * Writes directly to the posts table: no revision, no modified date, no KSES on
	 * content the current user did not write. Revisions are left unchanged.
	 *
	 * @param array<string, mixed> $old_metadata Attachment metadata before the replacement.
	 * @param array<string, mixed> $new_metadata Attachment metadata after the replacement.
	 * @return int Number of updated posts.
	 */
	public function update_posts( array $old_metadata, array $new_metadata ): int {
		global $wpdb;

		$replacements = self::get_replacements( $old_metadata, $new_metadata );

		if ( array() === $replacements || ! is_string( $old_metadata['file'] ?? null ) ) {
			return 0;
		}

		// Every file of the attachment starts with {dir}/{base name}.
		$prefix = self::get_uploads_path() . '/' . self::get_directory( $old_metadata ) . ImageReplacer::get_base_name( $old_metadata, $old_metadata['file'] );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- LIKE on post_content is not available through WP_Query; runs once per replacement.
		$posts = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_content FROM {$wpdb->posts} WHERE post_type NOT IN ( 'revision', 'attachment' ) AND post_content LIKE %s",
				'%' . $wpdb->esc_like( $prefix ) . '%'
			)
		);

		$updated = 0;

		foreach ( $posts as $post ) {
			$content = self::rewrite( (string) $post->post_content, $replacements );

			if ( $content === $post->post_content ) {
				continue;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- See method description; the cache is cleaned below.
			if ( false !== $wpdb->update( $wpdb->posts, array( 'post_content' => $content ), array( 'ID' => (int) $post->ID ) ) ) {
				clean_post_cache( (int) $post->ID );
				++$updated;
			}
		}

		return $updated;
	}

	/**
	 * Maps every old file to the new file of the same size.
	 *
	 * Keys and targets are URL paths ("/wp-content/uploads/2026/11/photo-1024x768.webp"),
	 * so absolute, protocol relative and root relative URLs all match. A size the new
	 * image does not have maps to the full size.
	 *
	 * @param array<string, mixed> $old_metadata Attachment metadata before the replacement.
	 * @param array<string, mixed> $new_metadata Attachment metadata after the replacement.
	 * @return array<string, array{path: string, old_size: ?int[], new_size: ?int[]}> Only entries whose path changed.
	 */
	public static function get_replacements( array $old_metadata, array $new_metadata ): array {
		if ( ! is_string( $old_metadata['file'] ?? null ) || ! is_string( $new_metadata['file'] ?? null ) ) {
			return array();
		}

		$old_base  = self::get_uploads_path() . '/' . self::get_directory( $old_metadata );
		$new_base  = self::get_uploads_path() . '/' . self::get_directory( $new_metadata );
		$new_full  = self::get_target( $new_metadata, null, null );
		$old_full  = self::get_dimensions( $old_metadata );
		$new_sizes = is_array( $new_metadata['sizes'] ?? null ) ? $new_metadata['sizes'] : array();

		// [ old file, size name or null for full, mime type of a `sources` entry or null, old dimensions ].
		$entries = array( array( wp_basename( $old_metadata['file'] ), null, null, $old_full ) );

		foreach ( self::get_sources( $old_metadata ) as $mime_type => $file ) {
			$entries[] = array( $file, null, $mime_type, $old_full );
		}

		foreach ( is_array( $old_metadata['sizes'] ?? null ) ? $old_metadata['sizes'] : array() as $name => $size ) {
			if ( ! is_array( $size ) || ! is_string( $size['file'] ?? null ) ) {
				continue;
			}

			$dimensions = self::get_dimensions( $size );
			$entries[]  = array( $size['file'], (string) $name, null, $dimensions );

			foreach ( self::get_sources( $size ) as $mime_type => $file ) {
				$entries[] = array( $file, (string) $name, $mime_type, $dimensions );
			}
		}

		$replacements = array();

		foreach ( $entries as [ $file, $size_name, $mime_type, $old_size ] ) {
			$target = self::get_target( $new_metadata, $size_name, $mime_type );

			$replacements[ $old_base . $file ] = array(
				'path'     => $new_base . $target[0],
				'old_size' => $old_size,
				'new_size' => $target[1],
			);
		}

		if ( is_string( $old_metadata['original_image'] ?? null ) ) {
			$original = is_string( $new_metadata['original_image'] ?? null ) ? $new_metadata['original_image'] : $new_full[0];

			$replacements[ $old_base . $old_metadata['original_image'] ] = array(
				'path'     => $new_base . $original,
				'old_size' => null,
				'new_size' => null,
			);
		}

		return array_filter(
			$replacements,
			static fn( array $replacement, string $old_path ): bool => $replacement['path'] !== $old_path,
			ARRAY_FILTER_USE_BOTH
		);
	}

	/**
	 * Replaces old file URLs in content and fixes width/height of affected img tags.
	 *
	 * width and height are only changed when they equal the old file's dimensions,
	 * so sizes the author set by hand stay.
	 *
	 * @param string                                                                   $content      Post content.
	 * @param array<string, array{path: string, old_size: ?int[], new_size: ?int[]}> $replacements From get_replacements().
	 * @return string
	 */
	public static function rewrite( string $content, array $replacements ): string {
		if ( array() === $replacements ) {
			return $content;
		}

		$processor = new \WP_HTML_Tag_Processor( $content );

		while ( $processor->next_tag( 'IMG' ) ) {
			$src         = $processor->get_attribute( 'src' );
			$path        = is_string( $src ) ? (string) wp_parse_url( $src, PHP_URL_PATH ) : '';
			$replacement = $replacements[ $path ] ?? null;

			if ( null === $replacement || null === $replacement['old_size'] || null === $replacement['new_size'] ) {
				continue;
			}

			if ( (string) $replacement['old_size'][0] === $processor->get_attribute( 'width' ) && (string) $replacement['old_size'][1] === $processor->get_attribute( 'height' ) ) {
				$processor->set_attribute( 'width', (string) $replacement['new_size'][0] );
				$processor->set_attribute( 'height', (string) $replacement['new_size'][1] );
			}
		}

		// strtr() replaces longest keys first and never rewrites a replaced part again.
		return strtr( $processor->get_updated_html(), array_map( static fn( array $replacement ): string => $replacement['path'], $replacements ) );
	}

	/**
	 * Returns the new file for a size and format, falling back to the full size.
	 *
	 * @param array<string, mixed> $metadata  New attachment metadata.
	 * @param string|null          $size_name Size name, null for the full size.
	 * @param string|null          $mime_type Mime type of a `sources` entry, null for the size's own file.
	 * @return array{0: string, 1: ?int[]} File name and dimensions.
	 */
	private static function get_target( array $metadata, ?string $size_name, ?string $mime_type ): array {
		$size = null !== $size_name && is_array( $metadata['sizes'][ $size_name ] ?? null ) && is_string( $metadata['sizes'][ $size_name ]['file'] ?? null )
			? $metadata['sizes'][ $size_name ]
			: null;

		if ( null === $size ) {
			$sources = self::get_sources( $metadata );
			$file    = null !== $mime_type && isset( $sources[ $mime_type ] ) ? $sources[ $mime_type ] : wp_basename( (string) $metadata['file'] );

			return array( $file, self::get_dimensions( $metadata ) );
		}

		$sources = self::get_sources( $size );

		return array( null !== $mime_type && isset( $sources[ $mime_type ] ) ? $sources[ $mime_type ] : $size['file'], self::get_dimensions( $size ) );
	}

	/**
	 * Returns the `sources` entries webp-uploads added (mime type => file name).
	 *
	 * @param array<string, mixed> $item Metadata or one size of it.
	 * @return array<string, string>
	 */
	private static function get_sources( array $item ): array {
		$sources = array();

		foreach ( is_array( $item['sources'] ?? null ) ? $item['sources'] : array() as $mime_type => $source ) {
			if ( is_array( $source ) && is_string( $source['file'] ?? null ) ) {
				$sources[ (string) $mime_type ] = $source['file'];
			}
		}

		return $sources;
	}

	/**
	 * Returns width and height, or null when unknown.
	 *
	 * @param array<string, mixed> $item Metadata or one size of it.
	 * @return int[]|null
	 */
	private static function get_dimensions( array $item ): ?array {
		return isset( $item['width'], $item['height'] ) ? array( (int) $item['width'], (int) $item['height'] ) : null;
	}

	/**
	 * Returns the attachment's directory relative to uploads, with a trailing slash ('' for the root).
	 *
	 * @param array<string, mixed> $metadata Attachment metadata.
	 * @return string
	 */
	private static function get_directory( array $metadata ): string {
		$directory = dirname( (string) $metadata['file'] );

		return '.' === $directory ? '' : $directory . '/';
	}

	/**
	 * Returns the URL path of the uploads directory without trailing slash, e.g. "/wp-content/uploads".
	 *
	 * @return string
	 */
	private static function get_uploads_path(): string {
		return untrailingslashit( (string) wp_parse_url( wp_get_upload_dir()['baseurl'], PHP_URL_PATH ) );
	}
}
