/**
 * A small accessibility checker for the screens the plugin renders. It is not a replacement for a screen reader or
 * axe, but it catches the mistakes that make a screen unusable without a mouse: controls without a name, labels that
 * point nowhere, duplicate ids, table headers that do not say what they head, progress bars without a value, images
 * without alt text, and positive tabindex values.
 *
 * `accessibilityProblems( root )` returns a list of strings; an accessible screen returns an empty list.
 */

const text = ( el ) => ( el.textContent || '' ).replace( /\s+/g, ' ' ).trim();

const byId = ( root, id ) => root.ownerDocument.getElementById( id );

/** The accessible name of an element, in the order browsers compute it (simplified). */
export function accessibleName( el ) {
	const labelledBy = el.getAttribute( 'aria-labelledby' );
	if ( labelledBy ) {
		const t = labelledBy.split( /\s+/ ).map( ( id ) => ( byId( el, id ) ? text( byId( el, id ) ) : '' ) ).join( ' ' ).trim();
		if ( t ) {
			return t;
		}
	}
	const aria = ( el.getAttribute( 'aria-label' ) || '' ).trim();
	if ( aria ) {
		return aria;
	}
	if ( el.id ) {
		const forLabel = Array.from( el.ownerDocument.querySelectorAll( 'label' ) ).find( ( l ) => l.getAttribute( 'for' ) === el.id );
		if ( forLabel && text( forLabel ) ) {
			return text( forLabel );
		}
	}
	const wrapping = el.closest( 'label' );
	if ( wrapping ) {
		const clone = wrapping.cloneNode( true );
		clone.querySelectorAll( 'input, select, textarea' ).forEach( ( n ) => n.remove() );
		if ( text( clone ) ) {
			return text( clone );
		}
	}
	if ( [ 'BUTTON', 'A' ].includes( el.tagName ) ) {
		const clone = el.cloneNode( true );
		clone.querySelectorAll( '[aria-hidden="true"], .screen-reader-text' ).forEach( ( n ) => ( n.classList.contains( 'screen-reader-text' ) ? null : n.remove() ) );
		if ( text( clone ) ) {
			return text( clone );
		}
		const img = el.querySelector( 'img[alt]' );
		if ( img && img.getAttribute( 'alt' ).trim() ) {
			return img.getAttribute( 'alt' ).trim();
		}
	}
	return ( el.getAttribute( 'title' ) || '' ).trim();
}

const hidden = ( el ) => !! el.closest( '[hidden], [aria-hidden="true"]' ) || el.type === 'hidden';

export function accessibilityProblems( root ) {
	const problems = [];
	const describe = ( el ) => `<${ el.tagName.toLowerCase() }${ el.id ? '#' + el.id : '' }${ el.className && typeof el.className === 'string' ? '.' + el.className.split( ' ' )[ 0 ] : '' }>`;

	root.querySelectorAll( 'input, select, textarea' ).forEach( ( el ) => {
		if ( hidden( el ) || [ 'submit', 'button', 'reset', 'image' ].includes( el.type ) ) {
			return;
		}
		if ( ! accessibleName( el ) ) {
			problems.push( `${ describe( el ) } form control has no label` );
		}
	} );

	root.querySelectorAll( 'button, [role="button"], a[href]' ).forEach( ( el ) => {
		if ( hidden( el ) ) {
			return;
		}
		if ( ! accessibleName( el ) ) {
			problems.push( `${ describe( el ) } ${ el.tagName === 'A' ? 'link' : 'button' } has no accessible name` );
		}
	} );

	root.querySelectorAll( 'label[for]' ).forEach( ( l ) => {
		if ( ! byId( root, l.getAttribute( 'for' ) ) ) {
			problems.push( `label for="${ l.getAttribute( 'for' ) }" points at nothing` );
		}
	} );

	const seen = new Set();
	root.querySelectorAll( '[id]' ).forEach( ( el ) => {
		if ( seen.has( el.id ) ) {
			problems.push( `duplicate id "${ el.id }"` );
		}
		seen.add( el.id );
	} );

	root.querySelectorAll( '[aria-labelledby], [aria-describedby], [aria-controls]' ).forEach( ( el ) => {
		[ 'aria-labelledby', 'aria-describedby', 'aria-controls' ].forEach( ( attr ) => {
			( el.getAttribute( attr ) || '' ).split( /\s+/ ).filter( Boolean ).forEach( ( id ) => {
				if ( ! byId( root, id ) ) {
					problems.push( `${ describe( el ) } ${ attr } refers to missing id "${ id }"` );
				}
			} );
		} );
	} );

	root.querySelectorAll( 'table' ).forEach( ( table ) => {
		if ( hidden( table ) ) {
			return;
		}
		if ( ! table.querySelector( 'th' ) ) {
			problems.push( `${ describe( table ) } table has no header cells` );
		}
		table.querySelectorAll( 'thead th' ).forEach( ( th ) => {
			if ( ! text( th ) && ! th.querySelector( '.screen-reader-text, [aria-label]' ) && ! th.getAttribute( 'aria-label' ) ) {
				problems.push( 'an empty column header has no hidden text' );
			}
		} );
	} );

	root.querySelectorAll( '[role="progressbar"]' ).forEach( ( el ) => {
		if ( ! el.hasAttribute( 'aria-valuenow' ) && ! el.hasAttribute( 'aria-valuetext' ) ) {
			problems.push( 'progressbar has no aria-valuenow' );
		}
		if ( ! accessibleName( el ) ) {
			problems.push( 'progressbar has no name' );
		}
	} );

	root.querySelectorAll( 'img' ).forEach( ( el ) => {
		if ( ! el.hasAttribute( 'alt' ) ) {
			problems.push( `${ describe( el ) } image has no alt attribute` );
		}
	} );

	root.querySelectorAll( '[tabindex]' ).forEach( ( el ) => {
		if ( parseInt( el.getAttribute( 'tabindex' ), 10 ) > 0 ) {
			problems.push( `${ describe( el ) } has a positive tabindex` );
		}
	} );

	root.querySelectorAll( '[role="alert"], [role="status"]' ).forEach( ( el ) => {
		if ( ! text( el ) && ! el.hasAttribute( 'aria-live' ) ) {
			// An empty live region is fine; it announces what is put into it later.
			return;
		}
	} );

	return problems;
}
