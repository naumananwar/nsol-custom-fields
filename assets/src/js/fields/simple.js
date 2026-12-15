/** Small behaviours: color picker, range output, true/false switch text. */

export function initColor( root = document ) {
	const $ = window.jQuery;
	if ( ! $ || ! $.fn.wpColorPicker ) {
		return;
	}
	root.querySelectorAll( '.nsol-color-picker' ).forEach( ( input ) => {
		if ( input.dataset.nsolInit ) {
			return;
		}
		input.dataset.nsolInit = '1';
		$( input ).wpColorPicker( {
			change() {
				// Let conditional logic and other listeners see the new value.
				setTimeout( () => input.dispatchEvent( new Event( 'change', { bubbles: true } ) ), 0 );
			},
			clear() {
				setTimeout( () => input.dispatchEvent( new Event( 'change', { bubbles: true } ) ), 0 );
			},
		} );
	} );
}

export function initRange( root = document ) {
	root.querySelectorAll( 'input[data-nsol-range]' ).forEach( ( input ) => {
		if ( input.dataset.nsolInit ) {
			return;
		}
		input.dataset.nsolInit = '1';
		const out = input.parentElement.querySelector( '.nsol-cf-range-value' );
		input.addEventListener( 'input', () => {
			if ( out ) {
				out.textContent = input.value;
			}
		} );
	} );
}
