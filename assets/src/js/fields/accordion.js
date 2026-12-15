/**
 * Accordion fields. The fields after an accordion belong to its panel until the next accordion.
 * An accordion with "endpoint" only closes the previous panel and shows nothing itself.
 */
export function initAccordions( root = document ) {
	root.querySelectorAll( '.nsol-cf-fields' ).forEach( ( container ) => {
		if ( container.dataset.nsolAcc ) {
			return;
		}
		const children = Array.from( container.querySelectorAll( ':scope > .nsol-cf-field[data-key]' ) );
		if ( ! children.some( ( c ) => c.dataset.type === 'accordion' ) ) {
			return;
		}
		container.dataset.nsolAcc = '1';

		const sections = [];
		let current = null;
		children.forEach( ( el ) => {
			if ( el.dataset.type === 'accordion' ) {
				if ( el.dataset.endpoint === '1' ) {
					el.classList.add( 'nsol-cf-accordion-endpoint' );
					current = null;
					return;
				}
				current = { marker: el, panel: [], open: el.dataset.open === '1', multi: el.dataset.multiExpand === '1' };
				sections.push( current );
			} else if ( current ) {
				current.panel.push( el );
			}
		} );

		const render = () => {
			sections.forEach( ( s ) => {
				s.button.setAttribute( 'aria-expanded', s.open ? 'true' : 'false' );
				s.marker.classList.toggle( 'is-open', s.open );
				s.panel.forEach( ( el ) => el.classList.toggle( 'nsol-cf-accordion-closed', ! s.open ) );
			} );
		};

		sections.forEach( ( s, i ) => {
			const btn = document.createElement( 'button' );
			btn.type = 'button';
			btn.className = 'nsol-cf-accordion__toggle';
			btn.textContent = s.marker.dataset.label || '';
			btn.id = `nsol-cf-accordion-${ i }-${ Math.random().toString( 36 ).slice( 2, 8 ) }`;
			btn.addEventListener( 'click', () => {
				const open = ! s.open;
				if ( open && ! s.multi ) {
					sections.forEach( ( other ) => {
						if ( other !== s && ! other.multi ) {
							other.open = false;
						}
					} );
				}
				s.open = open;
				render();
			} );
			s.marker.querySelector( '.nsol-cf-input' )?.replaceChildren( btn );
			s.button = btn;
		} );
		render();
	} );
}
