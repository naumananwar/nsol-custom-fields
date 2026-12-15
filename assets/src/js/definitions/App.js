import { useState, useEffect, useCallback } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { api } from './api';
import ListView from './components/ListView';
import EditorView from './components/EditorView';

/** Reads ?id=new|<n> from the URL. */
export function readIdParam( search = window.location.search ) {
	const value = new URLSearchParams( search ).get( 'id' );
	if ( value === 'new' ) {
		return 'new';
	}
	return /^[1-9][0-9]*$/.test( value || '' ) ? parseInt( value, 10 ) : null;
}

export default function App( { kindSlug, pageUrl, fieldGroupsUrl } ) {
	const [ kind, setKind ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ id, setId ] = useState( readIdParam() );

	useEffect( () => {
		api.config()
			.then( ( all ) => ( all[ kindSlug ] ? setKind( all[ kindSlug ] ) : setError( __( 'Unknown definition type.', 'nsol-custom-fields' ) ) ) )
			.catch( ( e ) => setError( e.message || __( 'Could not load this screen.', 'nsol-custom-fields' ) ) );
	}, [ kindSlug ] );

	useEffect( () => {
		const onPop = () => setId( readIdParam() );
		window.addEventListener( 'popstate', onPop );
		return () => window.removeEventListener( 'popstate', onPop );
	}, [] );

	const navigate = useCallback(
		( next, { replace = false } = {} ) => {
			const url = next === null ? pageUrl : `${ pageUrl }&id=${ next }`;
			window.history[ replace ? 'replaceState' : 'pushState' ]( {}, '', url );
			setId( next );
			window.scrollTo( 0, 0 );
		},
		[ pageUrl ]
	);

	if ( error ) {
		return <div className="notice notice-error"><p>{ error }</p></div>;
	}
	if ( ! kind ) {
		return <p>{ __( 'Loading…', 'nsol-custom-fields' ) }</p>;
	}
	return id === null ? (
		<ListView kind={ kind } navigate={ navigate } />
	) : (
		<EditorView key={ `${ kind.slug }-${ id }` } kind={ kind } id={ id } navigate={ navigate } fieldGroupsUrl={ fieldGroupsUrl } />
	);
}
