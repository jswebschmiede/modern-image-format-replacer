/**
 * Frontend entry. Loaded together with the [modern_image_format_replacer] shortcode.
 */
import '../css/frontend.css';

document.addEventListener( 'DOMContentLoaded', () => {
	const sections = document.querySelectorAll( '.modern-image-format-replacer' );

	sections.forEach( ( section ) => {
		section.dataset.ready = 'true';
	} );
} );
