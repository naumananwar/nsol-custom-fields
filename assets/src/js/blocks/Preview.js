import { useState, useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { blocksApi } from './api';

/** Server-side rendering of the block, exactly as the theme template outputs it. */
export default function Preview( { name, attributes, postId } ) {
	const [ html, setHtml ] = useState( null );
	const [ error, setError ] = useState( '' );
	const key = JSON.stringify( attributes );

	useEffect( () => {
		let live = true;
		const timer = setTimeout( () => {
			blocksApi
				.render( name, attributes, postId )
				.then( ( res ) => {
					if ( live ) {
						setError( '' );
						setHtml( res.html );
					}
				} )
				.catch( ( e ) => live && setError( e.message || __( 'The preview could not be loaded.', 'nsol-custom-fields' ) ) );
		}, 300 );
		return () => {
			live = false;
			clearTimeout( timer );
		};
	}, [ name, postId, key ] );

	if ( error ) {
		return <p className="nsol-error" role="alert">{ error }</p>;
	}
	if ( html === null ) {
		return <p className="nsol-muted">{ __( 'Loading preview…', 'nsol-custom-fields' ) }</p>;
	}
	if ( html.trim() === '' ) {
		return <p className="nsol-muted">{ __( 'This block has no output yet. Fill in its fields.', 'nsol-custom-fields' ) }</p>;
	}
	return (
		<div
			className="nsol-block-preview"
			// Links in a preview must not navigate away from the editor.
			onClickCapture={ ( e ) => e.target.closest?.( 'a' ) && e.preventDefault() }
			// The HTML is the output of the block's own template, the same markup visitors receive.
			dangerouslySetInnerHTML={ { __html: html } }
		/>
	);
}
