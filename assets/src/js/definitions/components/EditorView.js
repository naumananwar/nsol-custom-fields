import { useState, useEffect, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { api } from '../api';
import { blankDefinition, identifierFrom, IDENTIFIER_SOURCE, isFieldVisible } from '../util';
import FieldInput from './FieldInput';

export default function EditorView( { kind, id, navigate, fieldGroupsUrl } ) {
	const isNew = id === 'new';
	const [ def, setDef ] = useState( isNew ? blankDefinition( kind ) : null );
	const [ tab, setTab ] = useState( kind.sections[ 0 ].id );
	const [ saving, setSaving ] = useState( false );
	const [ dirty, setDirty ] = useState( false );
	const [ notice, setNotice ] = useState( null );
	const [ loadError, setLoadError ] = useState( '' );
	// Once someone types an identifier themselves it stops following the label.
	const identifierTouched = useRef( ! isNew );
	const dirtyRef = useRef( false );
	const saveRef = useRef( null );
	dirtyRef.current = dirty;

	useEffect( () => {
		if ( isNew ) {
			return undefined;
		}
		let live = true;
		api.get( kind.slug, id )
			.then( ( d ) => live && setDef( d ) )
			.catch( ( e ) => live && setLoadError( e.message || __( 'Could not load this definition.', 'nsol-custom-fields' ) ) );
		return () => {
			live = false;
		};
	}, [ kind.slug, id, isNew ] );

	useEffect( () => {
		const warn = ( e ) => {
			if ( dirtyRef.current ) {
				e.preventDefault();
				e.returnValue = '';
			}
		};
		const shortcut = ( e ) => {
			if ( ( e.metaKey || e.ctrlKey ) && ! e.altKey && ( e.key === 's' || e.key === 'S' ) ) {
				e.preventDefault();
				saveRef.current?.();
			}
		};
		window.addEventListener( 'beforeunload', warn );
		window.addEventListener( 'keydown', shortcut );
		return () => {
			window.removeEventListener( 'beforeunload', warn );
			window.removeEventListener( 'keydown', shortcut );
		};
	}, [] );

	if ( loadError ) {
		return <div className="notice notice-error"><p>{ loadError }</p></div>;
	}
	if ( ! def ) {
		return <p>{ __( 'Loading…', 'nsol-custom-fields' ) }</p>;
	}

	const fieldsByName = {};
	kind.sections.forEach( ( s ) => s.fields.forEach( ( f ) => ( fieldsByName[ f.name ] = f ) ) );

	const set = ( name, value ) => {
		const next = { ...def, [ name ]: value };
		const source = IDENTIFIER_SOURCE[ kind.slug ];
		if ( name === kind.identifier ) {
			identifierTouched.current = true;
		} else if ( isNew && ! identifierTouched.current && name === source.from ) {
			next[ kind.identifier ] = identifierFrom( value, { separator: source.separator, max: fieldsByName[ kind.identifier ].max } );
		}
		setDef( next );
		setDirty( true );
	};

	const save = async () => {
		setSaving( true );
		setNotice( null );
		try {
			const saved = isNew ? await api.create( kind.slug, def ) : await api.update( kind.slug, def.id, def );
			setDirty( false );
			dirtyRef.current = false;
			if ( isNew ) {
				navigate( saved.id, { replace: true } );
			} else {
				setDef( saved );
				setNotice( { type: 'success', message: __( 'Saved.', 'nsol-custom-fields' ) } );
			}
		} catch ( e ) {
			setNotice( { type: 'error', message: e.message || __( 'Saving failed.', 'nsol-custom-fields' ) } );
		} finally {
			setSaving( false );
		}
	};

	saveRef.current = save;

	const back = () => {
		// eslint-disable-next-line no-alert
		if ( ! dirty || window.confirm( __( 'You have unsaved changes. Leave without saving?', 'nsol-custom-fields' ) ) ) {
			setDirty( false );
			dirtyRef.current = false;
			navigate( null );
		}
	};

	const section = kind.sections.find( ( s ) => s.id === tab ) || kind.sections[ 0 ];
	const idChanged = ! isNew && def.id && def[ kind.identifier ] !== undefined;

	return (
		<div className="nsol-editor">
			<div className="nsol-appbar">
				<button type="button" className="button-link nsol-appbar__back" onClick={ back }>
					<span className="dashicons dashicons-arrow-left-alt2" aria-hidden="true" />
					{ kind.plural }
				</button>
				<div className="nsol-appbar__title">
					<h1>
						{ isNew
							? /* translators: %s: kind label, e.g. Post Type */ `${ __( 'New', 'nsol-custom-fields' ) } ${ kind.label }`
							: `${ __( 'Edit', 'nsol-custom-fields' ) } ${ kind.label }` }
					</h1>
				</div>
				<div className="nsol-appbar__actions">
					<span className="nsol-appbar__state" aria-live="polite">
						<span className={ `nsol-dot${ dirty ? ' is-dirty' : ' is-on' }` } aria-hidden="true" />
						{ dirty ? __( 'Unsaved changes', 'nsol-custom-fields' ) : __( 'All changes saved', 'nsol-custom-fields' ) }
					</span>
					<button type="button" className="button button-primary" disabled={ saving } onClick={ save }>
						{ saving ? __( 'Saving…', 'nsol-custom-fields' ) : __( 'Save Changes', 'nsol-custom-fields' ) }
					</button>
				</div>
			</div>

			{ notice && (
				<div className={ `notice notice-${ notice.type } inline` } role={ notice.type === 'error' ? 'alert' : 'status' }>
					<p>{ notice.message }</p>
				</div>
			) }

			{ kind.slug === 'options-pages' && ! isNew && (
				<p className="description">
					{ __( 'Fields appear on this page once a field group has the location "Options Page is equal to" this page.', 'nsol-custom-fields' ) }{ ' ' }
					<a href={ fieldGroupsUrl }>{ __( 'Field Groups', 'nsol-custom-fields' ) }</a>
				</p>
			) }
			{ kind.slug === 'blocks' && ! isNew && (
				<p className="description">
					{ __( 'Fields appear in this block once a field group has the location "Block is equal to" this block.', 'nsol-custom-fields' ) }{ ' ' }
					<a href={ fieldGroupsUrl }>{ __( 'Field Groups', 'nsol-custom-fields' ) }</a>
				</p>
			) }

			<div className="nav-tab-wrapper" role="tablist">
				{ kind.sections.map( ( s ) => (
					<button key={ s.id } type="button" role="tab" aria-selected={ tab === s.id } className={ `nav-tab${ tab === s.id ? ' nav-tab-active' : '' }` } onClick={ () => setTab( s.id ) }>
						{ s.label }
					</button>
				) ) }
			</div>

			<div className="nsol-panel nsol-definition-form" role="tabpanel">
				{ section.fields.map( ( field ) =>
					isFieldVisible( field, def ) ? (
						<FieldInput
							key={ field.name }
							field={ field }
							value={ def[ field.name ] }
							idPrefix={ `nsol-def-${ kind.slug }` }
							onChange={ ( value ) => set( field.name, value ) }
						/>
					) : null
				) }
				{ idChanged && section.id === kind.sections[ 0 ].id && (
					<p className="description">
						{ __( 'Changing the identifier of a saved definition detaches it from content that already uses the old one.', 'nsol-custom-fields' ) }
					</p>
				) }
				<div className="nsol-setting nsol-setting-card">
					<label className="nsol-switch">
						<input type="checkbox" checked={ def.active !== false } onChange={ ( e ) => set( 'active', e.target.checked ) } />
						<span className="nsol-switch__track" aria-hidden="true" />
						<span>{ __( 'Active', 'nsol-custom-fields' ) }</span>
					</label>
				</div>
			</div>

			<p className="submit">
				<button type="button" className="button button-primary button-large" disabled={ saving } onClick={ save }>
					{ saving ? __( 'Saving…', 'nsol-custom-fields' ) : __( 'Save Changes', 'nsol-custom-fields' ) }
				</button>
				{ dirty && <span className="nsol-muted"> { __( 'Unsaved changes', 'nsol-custom-fields' ) }</span> }
			</p>
		</div>
	);
}
