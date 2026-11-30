<?php
/**
 * Output of the [modern_image_format_replacer] shortcode.
 *
 * Utility classes use the Tailwind prefix "mifr:" (see assets/css/frontend.css),
 * so they never collide with theme classes.
 *
 * @var string                                                                  $greeting Greeting text, may be empty.
 * @var string                                                                  $intro    Plain text with line breaks, may be empty.
 * @var string                                                                  $layout   "list" or "grid".
 * @var array<int, array{title: string, url: string, date: string, featured: bool}> $items    Entries.
 *
 * @package modern-image-format-replacer
 */

declare( strict_types=1 );

\defined( 'ABSPATH' ) || exit;

$greeting ??= '';
$intro    ??= '';
$layout   ??= 'list';
$items    ??= array();

$list_classes = 'grid' === $layout
	? 'mifr:grid mifr:gap-4 mifr:sm:grid-cols-2 mifr:lg:grid-cols-3'
	: 'mifr:flex mifr:flex-col mifr:gap-3';
?>
<section class="modern-image-format-replacer mifr:my-6">
	<?php if ( '' !== $greeting ) : ?>
		<p class="mifr:mb-4 mifr:text-lg mifr:font-semibold"><?php echo esc_html( $greeting ); ?></p>
	<?php endif; ?>

	<?php if ( '' !== $intro ) : ?>
		<div class="mifr:mb-4"><?php echo wp_kses_post( wpautop( esc_html( $intro ) ) ); ?></div>
	<?php endif; ?>

	<?php if ( array() === $items ) : ?>
		<p class="mifr:text-sm mifr:opacity-70"><?php esc_html_e( 'Nothing to show yet.', 'modern-image-format-replacer' ); ?></p>
	<?php else : ?>
		<ul class="<?php echo esc_attr( $list_classes ); ?> mifr:m-0 mifr:list-none mifr:p-0">
			<?php foreach ( $items as $item ) : ?>
				<li class="mifr:rounded-lg mifr:border mifr:border-current/15 mifr:p-4">
					<a class="mifr:font-medium mifr:underline-offset-4 mifr:hover:underline" href="<?php echo esc_url( $item['url'] ); ?>">
						<?php echo esc_html( $item['title'] ); ?>
					</a>
					<?php if ( $item['featured'] ) : ?>
						<span class="mifr:ml-2 mifr:rounded-full mifr:bg-amber-100 mifr:px-2 mifr:py-0.5 mifr:text-xs mifr:text-amber-900">
							<?php esc_html_e( 'Featured', 'modern-image-format-replacer' ); ?>
						</span>
					<?php endif; ?>
					<?php if ( '' !== $item['date'] ) : ?>
						<p class="mifr:mt-1 mifr:mb-0 mifr:text-xs mifr:opacity-70"><?php echo esc_html( $item['date'] ); ?></p>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</section>
