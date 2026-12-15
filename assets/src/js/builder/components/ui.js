/**
 * Small shared pieces of the builder interface.
 */
import { useState, useEffect, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

/** Copy text to the clipboard; resolves true when it worked. */
export async function copyText( text ) {
	try {
		if ( window.navigator?.clipboard?.writeText ) {
			await window.navigator.clipboard.writeText( text );
			return true;
		}
	} catch ( e ) {
		// Fall through to the selection fallback.
	}
	try {
		const area = document.createElement( 'textarea' );
		area.value = text;
		area.setAttribute( 'readonly', '' );
		area.style.position = 'fixed';
		area.style.opacity = '0';
		document.body.appendChild( area );
		area.select();
		const ok = document.execCommand && document.execCommand( 'copy' );
		area.remove();
		return !! ok;
	} catch ( e ) {
		return false;
	}
}

/** A code chip that copies its value when clicked. */
export function CopyChip( { value, label, copyValue } ) {
	const [ copied, setCopied ] = useState( false );
	const timer = useRef( null );
	useEffect( () => () => clearTimeout( timer.current ), [] );
	if ( ! value ) {
		return null;
	}
	return (
		<button
			type="button"
			className={ `nsol-copy${ copied ? ' is-copied' : '' }` }
			title={ __( 'Copy to clipboard', 'nsol-custom-fields' ) }
			aria-label={ `${ label || __( 'Copy', 'nsol-custom-fields' ) }: ${ value }` }
			onClick={ async ( e ) => {
				e.stopPropagation();
				if ( await copyText( copyValue || value ) ) {
					setCopied( true );
					clearTimeout( timer.current );
					timer.current = setTimeout( () => setCopied( false ), 1500 );
				}
			} }
		>
			<span>{ copied ? __( 'Copied', 'nsol-custom-fields' ) : value }</span>
			<span className={ `dashicons ${ copied ? 'dashicons-yes' : 'dashicons-admin-page' }` } aria-hidden="true" />
		</button>
	);
}

/** An on/off switch drawn over a real checkbox (so labels, forms and assistive technology work as usual). */
export function Switch( { checked, onChange, label, id, description } ) {
	return (
		<label className="nsol-switch" htmlFor={ id }>
			<input id={ id } type="checkbox" checked={ !! checked } onChange={ ( e ) => onChange( e.target.checked ) } />
			<span className="nsol-switch__track" aria-hidden="true" />
			<span>
				{ label }
				{ description && <span className="description" style={ { display: 'block', fontWeight: 400 } }>{ description }</span> }
			</span>
		</label>
	);
}

/** One-line descriptions shown in the field type picker. */
export const TYPE_HINTS = () => ( {
	text: __( 'A single line of text', 'nsol-custom-fields' ),
	textarea: __( 'Several lines of plain text', 'nsol-custom-fields' ),
	number: __( 'A number, with optional limits', 'nsol-custom-fields' ),
	range: __( 'A number picked with a slider', 'nsol-custom-fields' ),
	email: __( 'A validated email address', 'nsol-custom-fields' ),
	url: __( 'A validated web address', 'nsol-custom-fields' ),
	password: __( 'Masked text', 'nsol-custom-fields' ),
	select: __( 'One or more choices from a list', 'nsol-custom-fields' ),
	checkbox: __( 'Tick any number of choices', 'nsol-custom-fields' ),
	radio: __( 'Pick exactly one choice', 'nsol-custom-fields' ),
	button_group: __( 'One choice as a row of buttons', 'nsol-custom-fields' ),
	true_false: __( 'A yes / no switch', 'nsol-custom-fields' ),
	image: __( 'An image from the media library', 'nsol-custom-fields' ),
	file: __( 'Any file from the media library', 'nsol-custom-fields' ),
	gallery: __( 'Several images, sortable', 'nsol-custom-fields' ),
	wysiwyg: __( 'Rich text with the WordPress editor', 'nsol-custom-fields' ),
	oembed: __( 'A YouTube, Vimeo or other embed', 'nsol-custom-fields' ),
	link: __( 'A link with text and target', 'nsol-custom-fields' ),
	post_object: __( 'One or more posts', 'nsol-custom-fields' ),
	page_link: __( 'The address of a post or archive', 'nsol-custom-fields' ),
	relationship: __( 'Posts picked from a searchable list', 'nsol-custom-fields' ),
	taxonomy: __( 'Categories, tags or other terms', 'nsol-custom-fields' ),
	user: __( 'One or more users', 'nsol-custom-fields' ),
	google_map: __( 'A place on a map', 'nsol-custom-fields' ),
	date_picker: __( 'A calendar date', 'nsol-custom-fields' ),
	date_time_picker: __( 'A date and a time', 'nsol-custom-fields' ),
	time_picker: __( 'A time of day', 'nsol-custom-fields' ),
	color_picker: __( 'A colour', 'nsol-custom-fields' ),
	message: __( 'A note shown to editors (stores nothing)', 'nsol-custom-fields' ),
	accordion: __( 'Folds the fields after it', 'nsol-custom-fields' ),
	tab: __( 'Splits the fields into tabs', 'nsol-custom-fields' ),
	group: __( 'Several fields kept together', 'nsol-custom-fields' ),
	repeater: __( 'Rows of the same fields, add as many as needed', 'nsol-custom-fields' ),
	flexible_content: __( 'Rows built from different layouts', 'nsol-custom-fields' ),
	clone: __( 'Reuse fields from another group', 'nsol-custom-fields' ),
} );
