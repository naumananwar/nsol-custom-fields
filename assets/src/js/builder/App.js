import { useState, useEffect, useCallback } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { api } from './api';
import ListView from './components/ListView';
import EditorView from './components/EditorView';

/** Reads ?group=new|<id> from the current URL. */
export function readGroupParam( search = window.location.search ) {
	const value = new URLSearchParams( search ).get( 'group' );
	if ( value === 'new' ) {
		return 'new';
	}
	return /^[1-9][0-9]*$/.test( value || '' ) ? parseInt( value, 10 ) : null;
}

export default function App( { pageUrl } ) {
	const [ config, setConfig ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ groupId, setGroupId ] = useState( readGroupParam() );

	useEffect( () => {
		api.config()
			.then( setConfig )
			.catch( ( e ) => setError( e.message || __( 'Could not load the builder.', 'nsol-custom-fields' ) ) );
	}, [] );

	useEffect( () => {
		const onPop = () => setGroupId( readGroupParam() );
		window.addEventListener( 'popstate', onPop );
		return () => window.removeEventListener( 'popstate', onPop );
	}, [] );

	const navigate = useCallback(
		( id, { replace = false } = {} ) => {
			const url = id === null ? pageUrl : `${ pageUrl }&group=${ id }`;
			window.history[ replace ? 'replaceState' : 'pushState' ]( {}, '', url );
			setGroupId( id );
			window.scrollTo( 0, 0 );
		},
		[ pageUrl ]
	);

	if ( error ) {
		return (
			<div className="notice notice-error">
				<p>{ error }</p>
			</div>
		);
	}
	if ( ! config ) {
		return <p>{ __( 'Loading…', 'nsol-custom-fields' ) }</p>;
	}
	return groupId === null ? (
		<ListView config={ config } navigate={ navigate } />
	) : (
		<EditorView key={ groupId } groupId={ groupId } config={ config } navigate={ navigate } />
	);
}
