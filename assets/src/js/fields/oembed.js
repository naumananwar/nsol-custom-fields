import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';
import { __ } from '@wordpress/i18n';

/**
 * oEmbed preview. The provider HTML is shown inside a sandboxed iframe (no same-origin access) so a
 * hostile or compromised provider cannot reach the admin page.
 */
export function initOembed( root = document ) {
	root.querySelectorAll( '.nsol-oembed' ).forEach( ( box ) => {
		if ( box.dataset.nsolInit ) {
			return;
		}
		box.dataset.nsolInit = '1';
		const input = box.querySelector( '.nsol-oembed__url' );
		const preview = box.querySelector( '.nsol-oembed__preview' );
		let timer = null;
		let token = 0;

		const message = ( text ) => {
			preview.replaceChildren();
			const p = document.createElement( 'p' );
			p.className = 'description';
			p.textContent = text;
			preview.appendChild( p );
		};

		const load = async () => {
			const url = input.value.trim();
			const mine = ++token;
			if ( ! /^https?:\/\//i.test( url ) ) {
				preview.replaceChildren();
				return;
			}
			message( __( 'Loading preview…', 'nsol-custom-fields' ) );
			const args = { url };
			if ( box.dataset.width ) {
				args.width = parseInt( box.dataset.width, 10 );
			}
			if ( box.dataset.height ) {
				args.height = parseInt( box.dataset.height, 10 );
			}
			try {
				const res = await apiFetch( { path: addQueryArgs( '/nsol/v1/oembed', args ) } );
				if ( mine !== token ) {
					return;
				}
				const frame = document.createElement( 'iframe' );
				frame.setAttribute( 'sandbox', 'allow-scripts allow-popups allow-presentation' );
				frame.setAttribute( 'referrerpolicy', 'no-referrer' );
				frame.title = __( 'Embed preview', 'nsol-custom-fields' );
				frame.className = 'nsol-oembed__frame';
				frame.style.height = `${ box.dataset.height || 315 }px`;
				frame.srcdoc = `<!doctype html><body style="margin:0">${ res.html }</body>`;
				preview.replaceChildren( frame );
			} catch ( e ) {
				if ( mine === token ) {
					message( e.message || __( 'No preview available.', 'nsol-custom-fields' ) );
				}
			}
		};

		input.addEventListener( 'input', () => {
			clearTimeout( timer );
			timer = setTimeout( load, 600 );
		} );
		if ( input.value ) {
			load();
		}
	} );
}
