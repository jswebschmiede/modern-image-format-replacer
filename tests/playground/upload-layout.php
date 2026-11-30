<?php
/**
 * Checks how webp-uploads stores a fresh upload (docs/webp-uploads-analysis.md, "Storage model").
 *
 * Fails when a webp-uploads update changes the layout our replace logic relies on.
 *
 * @package modern-image-format-replacer
 */

declare( strict_types=1 );

namespace Jswebforge\ModernImageFormatReplacer\Tests\Playground;

require __DIR__ . '/bootstrap.php';

print_environment();

// Default mode: the upload is converted and kept as original_image.
set_fallback( false );
$modern = substr( webp_uploads_get_upload_image_mime_transforms()['image/jpeg'][0], 6 );

echo "\n===== default mode, 1600x1200 =====\n";
$id   = upload( make_jpeg( 'layout-default.jpg', 1600, 1200 ) );
$meta = wp_get_attachment_metadata( $id );
dump( $id, 'layout-default' );
check( 'image/jpeg' === get_post_mime_type( $id ), 'post_mime_type stays image/jpeg' );
check( "layout-default.{$modern}" === wp_basename( $meta['file'] ), "attached file is layout-default.{$modern}" );
check( 'layout-default.jpg' === ( $meta['original_image'] ?? '' ), 'original_image is the upload' );
check( array( "image/{$modern}" ) === array_keys( $meta['sources'] ?? array() ), 'top level sources hold only the modern format' );
check( "image/{$modern}" === ( $meta['sizes']['medium']['mime-type'] ?? '' ), 'sub-sizes are in the modern format' );
check( array() === orphans( $id, 'layout-default' ), 'no orphans' );

// Default mode over the big image threshold.
echo "\n===== default mode, 3000x2000 =====\n";
$id   = upload( make_jpeg( 'layout-big.jpg', 3000, 2000 ) );
$meta = wp_get_attachment_metadata( $id );
dump( $id, 'layout-big' );
check( "layout-big-scaled.{$modern}" === wp_basename( $meta['file'] ), "attached file is layout-big-scaled.{$modern}" );
check( 'layout-big.jpg' === ( $meta['original_image'] ?? '' ), 'original_image is the upload' );
check( array() === orphans( $id, 'layout-big' ), 'no orphans' );

// Fallback mode: the upload stays, modern copies only exist in `sources`.
set_fallback( true );

echo "\n===== fallback mode, 1600x1200 =====\n";
$id   = upload( make_jpeg( 'layout-fallback.jpg', 1600, 1200 ) );
$meta = wp_get_attachment_metadata( $id );
dump( $id, 'layout-fallback' );
check( 'layout-fallback.jpg' === wp_basename( $meta['file'] ), 'attached file is the upload' );
check( ! isset( $meta['original_image'] ), 'no original_image' );
check( "layout-fallback-jpg.{$modern}" === ( $meta['sources'][ "image/{$modern}" ]['file'] ?? '' ), "full size modern copy is layout-fallback-jpg.{$modern}" );
check( "layout-fallback-300x225-jpg.{$modern}" === ( $meta['sizes']['medium']['sources'][ "image/{$modern}" ]['file'] ?? '' ), 'sub-size modern copy is named {name}-{w}x{h}-jpg.{ext}' );
check( isset( $meta['sizes']['1536x1536']['sources'] ), '1536x1536 gets sources in fallback mode' );
check( array() === orphans( $id, 'layout-fallback' ), 'no orphans' );

finish();
