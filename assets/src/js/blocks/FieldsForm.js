import { useState, useEffect, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { blocksApi } from './api';

/**
 * The field form of a block. The server renders the markup and validates what comes back; this component only
 * moves strings between the two and reports the clean data to the block.
 */
export default function FieldsForm( { name, data, postId, onData } ) {
	const [ html, setHtml ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ errors, setErrors ] = useState( {} );
	const formRef = useRef( null );
	const timer = useRef( null );
	const sequence = useRef( 0 );
	const dataRef = useRef( data );
	dataRef.current = data;

	const dataKey = JSON.stringify( data || {} );
	// The last data this form produced, so edits made here do not trigger a reload of the form itself.
	const lastSent = useRef( dataKey );

	// Load the form on mount, and again when the data changed from outside (undo, redo, another editor).
	useEffect( () => {
		if ( html !== null && dataKey === lastSent.current ) {
			return undefined;
		}
		let live = true;
		lastSent.current = dataKey;
		blocksApi
			.form( name, data || {}, postId )
			.then( ( res ) => {
				if ( live ) {
					setError( '' );
					setHtml( res.html );
				}
			} )
			.catch( ( e ) => live && setError( e.message || __( 'The fields could not be loaded.', 'nsol-custom-fields' ) ) );
		return () => {
			live = false;
		};
	}, [ name, postId, dataKey ] );

	// Wire the freshly rendered form: initialise widgets, listen for changes, tear down on replace/unmount.
	useEffect( () => {
		const el = formRef.current;
		if ( ! el || html === null ) {
			return undefined;
		}
		const send = async () => {
			const mine = ++sequence.current;
			const form = new URLSearchParams( new FormData( el ) ).toString();
			try {
				const res = await blocksApi.values( name, form, dataRef.current || {}, postId );
				if ( mine !== sequence.current ) {
					return; // A newer edit superseded this one.
				}
				lastSent.current = JSON.stringify( res.data );
				setErrors( res.errors || {} );
				setError( '' );
				onData( res.data );
			} catch ( e ) {
				if ( mine === sequence.current ) {
					setError( e.message || __( 'The fields could not be saved.', 'nsol-custom-fields' ) );
				}
			}
		};
		const schedule = () => {
			clearTimeout( timer.current );
			timer.current = setTimeout( send, 500 );
		};
		window.nsolCfInit?.( el );
		[ 'input', 'change', 'nsol:change' ].forEach( ( ev ) => el.addEventListener( ev, schedule ) );
		return () => {
			clearTimeout( timer.current );
			[ 'input', 'change', 'nsol:change' ].forEach( ( ev ) => el.removeEventListener( ev, schedule ) );
			window.nsolCfDestroy?.( el );
		};
	}, [ html ] );

	if ( error && html === null ) {
		return <div className="notice notice-error inline"><p>{ error }</p></div>;
	}
	if ( html === null ) {
		return <p className="nsol-muted">{ __( 'Loading fields…', 'nsol-custom-fields' ) }</p>;
	}
	if ( html.trim() === '' ) {
		return (
			<p className="nsol-muted">
				{ __( 'No field group is assigned to this block yet. Create one with the location "Block is equal to" this block.', 'nsol-custom-fields' ) }
			</p>
		);
	}
	const messages = Object.values( errors ).flatMap( ( m ) => String( m ).split( '\n' ) );
	return (
		<>
			<form
				ref={ formRef }
				className="nsol-block-form"
				onSubmit={ ( e ) => e.preventDefault() }
				// The markup comes from this plugin's own server-side renderer, which escapes every value.
				dangerouslySetInnerHTML={ { __html: html } }
			/>
			{ error && <p className="nsol-error" role="alert">{ error }</p> }
			{ messages.length > 0 && (
				<div className="notice notice-warning inline" role="alert">
					<p>{ __( 'Some values were not accepted:', 'nsol-custom-fields' ) }</p>
					<ul>
						{ messages.map( ( m, i ) => (
							<li key={ i }>{ m }</li>
						) ) }
					</ul>
				</div>
			) }
		</>
	);
}
