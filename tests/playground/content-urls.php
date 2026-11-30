<?php
/**
 * Checks that ContentUrlUpdater points post content to the new files after a replacement.
 *
 * @package modern-image-format-replacer
 */

declare( strict_types=1 );

namespace Jswebforge\ModernImageFormatReplacer\Tests\Playground;

use Jswebforge\ModernImageFormatReplacer\Services\ContentUrlUpdater;
use Jswebforge\ModernImageFormatReplacer\Services\ImageReplacer;

require __DIR__ . '/bootstrap.php';

/**
 * Builds content that refers to the attachment in the usual ways.
 *
 * @param int $id Attachment ID.
 * @return string
 */
function build_content( int $id ): string {
	$full  = wp_get_attachment_image_url( $id, 'full' );
	$large = wp_get_attachment_image_src( $id, 'large' );
	$dir   = dirname( $full );

	return implode(
		"\n",
		array(
			"<!-- wp:image {\"id\":{$id},\"sizeSlug\":\"large\",\"linkDestination\":\"media\"} -->",
			"<figure class=\"wp-block-image size-large\"><a href=\"{$full}\"><img src=\"{$large[0]}\" alt=\"\" class=\"wp-image-{$id}\"/></a></figure>",
			'<!-- /wp:image -->',
			"<p><img class=\"size-large wp-image-{$id}\" src=\"{$large[0]}\" width=\"{$large[1]}\" height=\"{$large[2]}\" alt=\"classic\" /></p>",
			"<p><img class=\"wp-image-{$id}\" src=\"{$large[0]}\" width=\"500\" alt=\"custom width\" /></p>",
			"<!-- wp:cover {\"url\":\"{$full}\",\"id\":{$id}} /-->",
			"<p><img src=\"{$dir}/unrelated-1024x768.webp\" alt=\"other attachment\" /></p>",
		)
	);
}

/**
 * Returns all img tags of a post's raw content.
 *
 * @param int $post_id Post ID.
 * @return string[]
 */
function img_tags( int $post_id ): array {
	preg_match_all( '/<img[^>]+>/', get_post( $post_id )->post_content, $matches );
	return $matches[0];
}

print_environment();
$uploads = wp_get_upload_dir();

foreach ( array( false, true ) as $fallback ) {
	set_fallback( $fallback );
	$mode = $fallback ? 'fallback' : 'default';

	foreach ( array(
		'same' => array( 1200, 900 ),
		'wide' => array( 1600, 900 ),
		'small' => array( 800, 600 ),
	) as $case => [ $w, $h ] ) {
		$prefix = "cu-{$mode}-{$case}";
		echo "\n===== {$prefix}: 1600x1200 -> {$w}x{$h} =====\n";

		$id       = upload( make_jpeg( "{$prefix}.jpg", 1600, 1200 ) );
		$post_id  = wp_insert_post(
			array(
				'post_status'  => 'publish',
				'post_title'   => $prefix,
				'post_content' => build_content( $id ),
			)
		);
		$modified = get_post( $post_id )->post_modified_gmt;
		$before   = get_post( $post_id )->post_content;

		$old_metadata = wp_get_attachment_metadata( $id );
		$staged       = dirname( (string) get_attached_file( $id ) ) . "/incoming-{$prefix}.jpg";
		rename( make_jpeg( "incoming-{$prefix}.jpg", $w, $h, 13 ), $staged );
		check( true === ( new ImageReplacer() )->replace( $id, $staged ), "{$prefix}: replaced" );
		$updated = ( new ContentUrlUpdater() )->update_posts( $old_metadata, wp_get_attachment_metadata( $id ) );

		$after = get_post( $post_id )->post_content;
		echo $after . "\n";

		$large = wp_get_attachment_image_src( $id, 'large' );
		$full  = wp_get_attachment_image_url( $id, 'full' );
		$tags  = img_tags( $post_id );

		// Every URL of this attachment in the content must exist on disk.
		preg_match_all( '#' . preg_quote( $uploads['baseurl'], '#' ) . '/([^"\s]+)#', $after, $urls );
		$missing = array_filter( $urls[1], static fn( $path ) => ! str_contains( $path, 'unrelated' ) && ! file_exists( $uploads['basedir'] . '/' . $path ) );

		if ( 'same' === $case ) {
			check( 0 === $updated && $before === $after, "{$prefix}: same file names, content unchanged" );
		} else {
			check( 1 === $updated, "{$prefix}: one post updated (got {$updated})" );
		}
		check( array() === $missing, "{$prefix}: every URL in the content exists" . ( $missing ? ' (missing: ' . implode( ', ', $missing ) . ')' : '' ) );
		check( str_contains( $tags[0], 'src="' . $large[0] . '"' ), "{$prefix}: image block src is the new large size" );
		check( str_contains( $after, "<a href=\"{$full}\">" ) && str_contains( $after, "\"url\":\"{$full}\"" ), "{$prefix}: media link and cover url point to the new full size" );
		check( str_contains( $tags[1], "width=\"{$large[1]}\" height=\"{$large[2]}\"" ), "{$prefix}: classic img width/height match the new size" );
		check( str_contains( $tags[2], 'width="500"' ) && ! str_contains( $tags[2], 'height=' ), "{$prefix}: hand-set width is kept" );
		check( str_contains( $tags[3], '/unrelated-1024x768.webp' ), "{$prefix}: unrelated URL is kept" );
		check( get_post( $post_id )->post_modified_gmt === $modified && array() === wp_get_post_revisions( $post_id ), "{$prefix}: no revision, modified date unchanged" );
	}
}

finish();
