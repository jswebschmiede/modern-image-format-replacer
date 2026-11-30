/**
 * Media modal entry: adds a "Replace file" button to the attachment details.
 *
 * Covers the sidebar of the media modal (block editor, "Add Media") and the
 * two-column details of the media library grid. Both views are
 * wp.media.view.Attachment.Details or extend it.
 */
import apiFetch from '@wordpress/api-fetch';
import { __, _n, sprintf } from '@wordpress/i18n';

const ACCEPT = 'image/jpeg,image/png,image/gif,image/webp,image/avif';
const Details = window.wp?.media?.view?.Attachment?.Details;

if ( Details ) {
	const render = Details.prototype.render;

	Details.prototype.render = function ( ...args ) {
		const result = render.apply( this, args );
		addReplaceButton( this );
		return result;
	};
}

/**
 * Inserts the button into a rendered details view.
 *
 * @param {Object} view wp.media.view.Attachment.Details instance.
 */
function addReplaceButton( view ) {
	const data = view.model.toJSON();

	// Same condition core uses for "Edit more details".
	if ( 'image' !== data.type || data.uploading || ! data.nonces?.update ) {
		return;
	}

	const button = document.createElement( 'button' );
	button.type = 'button';
	button.className = 'button-link mifr-replace-file';
	button.textContent = __( 'Replace file', 'modern-image-format-replacer' );

	const status = document.createElement( 'div' );
	status.className = 'mifr-replace-status';
	status.setAttribute( 'role', 'status' );

	button.addEventListener( 'click', () =>
		pickFile( ( file ) => replace( view, file, button, status ) )
	);

	const removeButton = view.el.querySelector(
		'.delete-attachment, .trash-attachment, .untrash-attachment'
	);
	const actions = view.el.querySelector( '.actions' );

	if ( actions ) {
		// Two-column details: "View media file | Edit more details | … | Delete permanently".
		const separator = document.createElement( 'span' );
		separator.className = 'links-separator';
		separator.textContent = '|';

		if ( removeButton && actions.contains( removeButton ) ) {
			removeButton.before( button, separator );
		} else {
			actions.append( separator, button );
		}

		actions.after( status );
		return;
	}

	// Sidebar: one item per line.
	const wrapper = document.createElement( 'div' );
	wrapper.append( button, status );

	if ( removeButton ) {
		removeButton.before( wrapper );
	} else {
		view.el.querySelector( '.attachment-info .details' )?.append( wrapper );
	}
}

/**
 * Opens the browser's file dialog.
 *
 * @param {(file: File) => void} onSelect Receives the selected file.
 */
function pickFile( onSelect ) {
	const input = document.createElement( 'input' );
	input.type = 'file';
	input.accept = ACCEPT;
	input.addEventListener( 'change', () => {
		if ( input.files.length ) {
			onSelect( input.files[ 0 ] );
		}
	} );
	input.click();
}

/**
 * Uploads the file and updates the attachment model.
 *
 * @param {Object}            view   Details view.
 * @param {File}              file   New image.
 * @param {HTMLButtonElement} button Replace button.
 * @param {HTMLElement}       status Status line below the button.
 */
async function replace( view, file, button, status ) {
	const { model } = view;

	// eslint-disable-next-line no-alert -- Deleting the old files cannot be undone.
	const confirmed = window.confirm(
		sprintf(
			/* translators: 1: current file name, 2: name of the selected file. */
			__(
				'Replace "%1$s" with "%2$s"? The current file and all its sizes will be deleted. The attachment keeps its ID, title and file name. Links in posts are updated to the new sizes.',
				'modern-image-format-replacer'
			),
			model.get( 'filename' ),
			file.name
		)
	);

	if ( ! confirmed ) {
		return;
	}

	button.disabled = true;
	status.textContent = __( 'Replacing…', 'modern-image-format-replacer' );

	const body = new window.FormData();
	body.append( 'file', file );

	try {
		const { attachment, updated_posts: updatedPosts } = await apiFetch( {
			path: `/modern-image-format-replacer/v1/attachments/${ model.id }/replace`,
			method: 'POST',
			body,
		} );
		const urls = getUrls( attachment );

		await reloadFromServer( urls );
		model.set( attachment );

		// Details views do not re-render on model changes.
		if ( view.el.isConnected ) {
			view.render();
			view.el.querySelector( '.mifr-replace-status' ).textContent =
				sprintf(
					/* translators: %d: number of posts whose image links were updated. */
					_n(
						'File replaced. Links updated in %d post.',
						'File replaced. Links updated in %d posts.',
						updatedPosts,
						'modern-image-format-replacer'
					),
					updatedPosts
				);
		}

		refreshImages( urls );
	} catch ( error ) {
		button.disabled = false;
		status.textContent =
			error?.message ||
			__(
				'The file could not be replaced.',
				'modern-image-format-replacer'
			);
	}
}

/**
 * Returns the URLs of the full size and all sub-sizes.
 *
 * @param {Object} attachment Response of wp_prepare_attachment_for_js().
 * @return {string[]} URLs.
 */
function getUrls( attachment ) {
	const sizes = Object.values( attachment.sizes || {} ).map(
		( size ) => size.url
	);

	return [ ...new Set( [ attachment.url, ...sizes ].filter( Boolean ) ) ];
}

/**
 * Refreshes the browser's HTTP cache, so later page loads show the new files.
 *
 * File names usually stay the same, so the old files may be cached.
 *
 * @param {string[]} urls File URLs.
 */
function reloadFromServer( urls ) {
	return Promise.allSettled(
		urls.map( ( url ) => window.fetch( url, { cache: 'reload' } ) )
	);
}

/**
 * Re-requests images on the current page that show one of the URLs.
 *
 * The page keeps decoded images per URL, so an unchanged src shows the old
 * image. Only the DOM gets a query string; the model keeps the clean URLs.
 *
 * @param {string[]} urls File URLs.
 */
function refreshImages( urls ) {
	const version = Date.now();

	document.querySelectorAll( 'img' ).forEach( ( img ) => {
		const src = img.getAttribute( 'src' );

		if ( urls.includes( src ) ) {
			img.src = `${ src }${
				src.includes( '?' ) ? '&' : '?'
			}mifr-replaced=${ version }`;
		}
	} );
}
