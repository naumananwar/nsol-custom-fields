import { __ } from '@wordpress/i18n';

/** Image and file fields: WordPress Media Library modal. */
export function initMedia( root = document ) {
	root.querySelectorAll( '.nsol-media' ).forEach( ( box ) => {
		if ( box.dataset.nsolInit ) {
			return;
		}
		box.dataset.nsolInit = '1';

		const input = box.querySelector( 'input[type="hidden"]' );
		const preview = box.querySelector( '.nsol-media__preview' );
		const addBtn = box.querySelector( '.nsol-media__add' );
		const removeBtn = box.querySelector( '.nsol-media__remove' );
		const isImage = box.dataset.kind === 'image';
		let frame = null;

		const notify = () => input.dispatchEvent( new Event( 'change', { bubbles: true } ) );

		const show = ( attachment ) => {
			preview.replaceChildren();
			if ( isImage && attachment.type === 'image' ) {
				const size = box.dataset.previewSize;
				const url = attachment.sizes?.[ size ]?.url || attachment.sizes?.medium?.url || attachment.url;
				const img = document.createElement( 'img' );
				img.src = url;
				img.alt = attachment.alt || '';
				img.className = 'nsol-media__image';
				preview.appendChild( img );
			} else {
				const icon = document.createElement( 'span' );
				icon.className = 'dashicons dashicons-media-default';
				icon.setAttribute( 'aria-hidden', 'true' );
				const link = document.createElement( 'a' );
				link.href = attachment.url;
				link.target = '_blank';
				link.rel = 'noopener';
				link.textContent = attachment.filename || attachment.title;
				preview.append( icon, ' ', link );
			}
			addBtn.textContent = isImage ? __( 'Replace image', 'nsol-custom-fields' ) : __( 'Replace file', 'nsol-custom-fields' );
			removeBtn.hidden = false;
		};

		addBtn.addEventListener( 'click', () => {
			if ( ! window.wp?.media ) {
				return;
			}
			if ( ! frame ) {
				frame = window.wp.media( {
					title: box.dataset.title,
					button: { text: box.dataset.button },
					library: isImage ? { type: 'image' } : {},
					multiple: false,
				} );
				frame.on( 'select', () => {
					const attachment = frame.state().get( 'selection' ).first().toJSON();
					input.value = String( attachment.id );
					show( attachment );
					notify();
				} );
			}
			frame.open();
		} );

		box._nsolWidget = {
			getState: () => ( { value: input.value, preview: preview.innerHTML, add: addBtn.textContent, removeHidden: removeBtn.hidden } ),
			setState: ( state ) => {
				input.value = state.value;
				preview.innerHTML = state.preview;
				addBtn.textContent = state.add;
				removeBtn.hidden = state.removeHidden;
			},
		};

		removeBtn.addEventListener( 'click', () => {
			input.value = '';
			preview.replaceChildren();
			addBtn.textContent = isImage ? __( 'Add image', 'nsol-custom-fields' ) : __( 'Add file', 'nsol-custom-fields' );
			removeBtn.hidden = true;
			notify();
		} );
	} );
}
