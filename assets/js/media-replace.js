/**
 * "Replace file" for image attachments.
 *
 * - Media modal sidebar (block editor, "Add Media") and the two-column details
 *   of the media library grid: the button is added to
 *   wp.media.view.Attachment.Details, which both views are or extend.
 * - Media list view and attachment edit screen: PHP renders buttons with
 *   [data-mifr-replace] (src/Controllers/MediaScreenController.php).
 */
import apiFetch from '@wordpress/api-fetch';
import { __, _n, sprintf } from '@wordpress/i18n';
import '../css/media-replace.css';

const ACCEPT = 'image/jpeg,image/png,image/gif,image/webp,image/avif';

/*
 * Tailwind classes. Core's unlayered `.wp-core-ui .button-link` underlines,
 * so no-underline needs the important modifier.
 */
const BUTTON_CLASSES = 'button-link mifr-replace-file mifr:no-underline!';
const ACTIONS_CLASSES = [
	'mifr:flex',
	'mifr:flex-wrap',
	'mifr:items-baseline',
	'mifr:gap-x-1',
];

const Details = window.wp?.media?.view?.Attachment?.Details;

if ( Details ) {
	const render = Details.prototype.render;

	Details.prototype.render = function ( ...args ) {
		const result = render.apply( this, args );
		addModalButton( this );
		return result;
	};
}

document.addEventListener( 'click', ( event ) => {
	const button = event.target.closest( '[data-mifr-replace]' );

	if ( button ) {
		event.preventDefault();
		pickFile( ( file ) => replaceOnPage( button, file ) );
	}
} );

/**
 * Inserts the button into a rendered details view of the media modal.
 *
 * @param {Object} view wp.media.view.Attachment.Details instance.
 */
function addModalButton( view ) {
	const data = view.model.toJSON();

	// Same condition core uses for "Edit more details".
	if ( 'image' !== data.type || data.uploading || ! data.nonces?.update ) {
		return;
	}

	const button = document.createElement( 'button' );
	button.type = 'button';
	button.className = BUTTON_CLASSES;
	button.textContent = __( 'Replace file', 'modern-image-format-replacer' );

	const status = createStatus( 'div' );

	button.addEventListener( 'click', () =>
		pickFile( ( file ) => replaceInModal( view, file, button, status ) )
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

		// Spacing no longer depends on whitespace between the template's elements.
		actions.classList.add( ...ACTIONS_CLASSES );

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
 * Replaces the file from the media modal and updates the attachment model.
 *
 * @param {Object}            view   Details view.
 * @param {File}              file   New image.
 * @param {HTMLButtonElement} button Replace button.
 * @param {HTMLElement}       status Status line.
 */
async function replaceInModal( view, file, button, status ) {
	const { model } = view;

	if ( ! confirmReplace( model.get( 'filename' ), file ) ) {
		return;
	}

	button.disabled = true;
	status.textContent = __( 'Replacing…', 'modern-image-format-replacer' );

	try {
		const { attachment, updated_posts: updatedPosts } = await sendFile(
			model.id,
			file
		);
		const urls = getUrls( attachment );

		await reloadFromServer( urls );
		model.set( attachment );

		// Details views do not re-render on model changes.
		if ( view.el.isConnected ) {
			view.render();
			view.el.querySelector( '.mifr-replace-status' ).textContent =
				getDoneMessage( updatedPosts );
		}

		refreshImages( urls );
	} catch ( error ) {
		button.disabled = false;
		status.textContent = getErrorMessage( error );
	}
}

/**
 * Replaces the file from a PHP rendered button and reloads the page.
 *
 * @param {HTMLButtonElement} button Button with data-mifr-replace (ID) and data-mifr-filename.
 * @param {File}              file   New image.
 */
async function replaceOnPage( button, file ) {
	if ( ! confirmReplace( button.dataset.mifrFilename, file ) ) {
		return;
	}

	let status = button.parentElement.querySelector( '.mifr-replace-status' );

	if ( ! status ) {
		status = createStatus( 'span' );
		status.classList.add( 'mifr:ms-1' );
		button.after( status );
	}

	button.disabled = true;
	status.textContent = __( 'Replacing…', 'modern-image-format-replacer' );

	try {
		const { attachment, updated_posts: updatedPosts } = await sendFile(
			Number( button.dataset.mifrReplace ),
			file
		);

		status.textContent = getDoneMessage( updatedPosts );
		await reloadFromServer( getUrls( attachment ) );
		window.location.reload();
	} catch ( error ) {
		button.disabled = false;
		status.textContent = getErrorMessage( error );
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
 * Asks before the old files are deleted.
 *
 * @param {string} currentName Current file name.
 * @param {File}   file        New image.
 * @return {boolean} Whether the user confirmed.
 */
function confirmReplace( currentName, file ) {
	// eslint-disable-next-line no-alert -- Deleting the old files cannot be undone.
	return window.confirm(
		sprintf(
			/* translators: 1: current file name, 2: name of the selected file. */
			__(
				'Replace "%1$s" with "%2$s"? The current file and all its sizes will be deleted. The attachment keeps its ID, title and file name. Links in posts are updated to the new sizes.',
				'modern-image-format-replacer'
			),
			currentName,
			file.name
		)
	);
}

/**
 * Uploads the new image to the replace route.
 *
 * @param {number} id   Attachment ID.
 * @param {File}   file New image.
 * @return {Promise<Object>} { attachment, updated_posts }.
 */
function sendFile( id, file ) {
	const body = new window.FormData();
	body.append( 'file', file );

	return apiFetch( {
		path: `/modern-image-format-replacer/v1/attachments/${ id }/replace`,
		method: 'POST',
		body,
	} );
}

/**
 * Creates an empty status element that screen readers announce.
 *
 * @param {string} tagName Element name.
 * @return {HTMLElement} Status element.
 */
function createStatus( tagName ) {
	const status = document.createElement( tagName );
	status.className = 'mifr-replace-status';
	status.setAttribute( 'role', 'status' );
	return status;
}

/**
 * Returns the success message.
 *
 * @param {number} updatedPosts Number of posts whose links were updated.
 * @return {string} Message.
 */
function getDoneMessage( updatedPosts ) {
	return sprintf(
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

/**
 * Returns the error message of a failed request.
 *
 * @param {Object} error apiFetch error.
 * @return {string} Message.
 */
function getErrorMessage( error ) {
	return (
		error?.message ||
		__( 'The file could not be replaced.', 'modern-image-format-replacer' )
	);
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
