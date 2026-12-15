import { useState, useEffect, useRef } from '@wordpress/element';
import { __, sprintf, _n } from '@wordpress/i18n';
import { api } from '../api';
import { newGroup, toPayload, summarizeLocation } from '../util';
import FieldList from './FieldList';
import LocationEditor from './LocationEditor';
import { CopyChip, Switch } from './ui';

const countFields = ( fields ) =>
	( fields || [] ).reduce( ( n, f ) => n + 1 + countFields( f.sub_fields ) + ( f.layouts || [] ).reduce( ( m, l ) => m + countFields( l.sub_fields ), 0 ), 0 );

const isMac = () => typeof window !== 'undefined' && /Mac|iPhone|iPad/.test( window.navigator?.platform || '' );

export default function EditorView( { groupId, config, navigate } ) {
	const isNew = groupId === 'new';
	const [ group, setGroup ] = useState( isNew ? newGroup() : null );
	const [ tab, setTab ] = useState( 'fields' );
	const [ saving, setSaving ] = useState( false );
	const [ dirty, setDirty ] = useState( false );
	const [ notice, setNotice ] = useState( null );
	const [ loadError, setLoadError ] = useState( '' );
	const dirtyRef = useRef( false );
	const saveRef = useRef( null );
	dirtyRef.current = dirty;

	useEffect( () => {
		if ( isNew ) {
			setGroup( newGroup() );
			return undefined;
		}
		let live = true;
		api.get( groupId )
			.then( ( g ) => live && setGroup( g ) )
			.catch( ( e ) => live && setLoadError( e.message || __( 'Could not load the field group.', 'nsol-custom-fields' ) ) );
		return () => {
			live = false;
		};
	}, [ groupId, isNew ] );

	useEffect( () => {
		const warn = ( e ) => {
			if ( dirtyRef.current ) {
				e.preventDefault();
				e.returnValue = '';
			}
		};
		// Ctrl+S / Cmd+S saves, like everywhere else in WordPress.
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

	// Success messages fade away; errors stay until the next action.
	useEffect( () => {
		if ( notice?.type !== 'success' ) {
			return undefined;
		}
		const t = setTimeout( () => setNotice( null ), 4000 );
		return () => clearTimeout( t );
	}, [ notice ] );

	if ( loadError ) {
		return (
			<div className="notice notice-error">
				<p>{ loadError }</p>
			</div>
		);
	}
	if ( ! group ) {
		return <p className="nsol-muted">{ __( 'Loading…', 'nsol-custom-fields' ) }</p>;
	}

	const update = ( patch ) => {
		setGroup( { ...group, ...patch } );
		setDirty( true );
	};

	const save = async () => {
		if ( saving ) {
			return;
		}
		setSaving( true );
		setNotice( null );
		try {
			const saved = isNew ? await api.create( toPayload( group ) ) : await api.update( group.id, toPayload( group ) );
			setDirty( false );
			dirtyRef.current = false;
			if ( isNew ) {
				navigate( saved.id, { replace: true } );
			} else {
				setGroup( saved );
				setNotice( { type: 'success', message: __( 'Field group saved.', 'nsol-custom-fields' ) } );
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

	const total = countFields( group.fields );
	const rules = ( group.location || [] ).reduce( ( n, g ) => n + g.length, 0 );
	const where = summarizeLocation( group.location, config.locationParams );
	const tabs = [
		{ id: 'fields', label: __( 'Fields', 'nsol-custom-fields' ), count: total },
		{ id: 'location', label: __( 'Location', 'nsol-custom-fields' ), count: rules },
		{ id: 'settings', label: __( 'Settings', 'nsol-custom-fields' ) },
	];
	const firstName = ( group.fields || [] ).find( ( f ) => f.name )?.name || 'field_name';

	return (
		<div className="nsol-editor">
			<div className="nsol-appbar">
				<button type="button" className="button-link nsol-appbar__back" onClick={ back }>
					<span className="dashicons dashicons-arrow-left-alt2" aria-hidden="true" />
					{ __( 'All field groups', 'nsol-custom-fields' ) }
				</button>
				<div className="nsol-appbar__title">
					<h1>
						{ isNew ? __( 'New Field Group', 'nsol-custom-fields' ) : __( 'Edit Field Group', 'nsol-custom-fields' ) }
						{ group.title && <span className="nsol-muted" style={ { fontWeight: 400 } }> · { group.title }</span> }
					</h1>
				</div>
				<div className="nsol-appbar__actions">
					<span className="nsol-appbar__state" aria-live="polite">
						<span className={ `nsol-dot${ dirty ? ' is-dirty' : ' is-on' }` } aria-hidden="true" />
						{ dirty ? __( 'Unsaved changes', 'nsol-custom-fields' ) : __( 'All changes saved', 'nsol-custom-fields' ) }
					</span>
					<button type="button" className="button button-primary" disabled={ saving } onClick={ save }>
						{ saving ? __( 'Saving…', 'nsol-custom-fields' ) : __( 'Save Changes', 'nsol-custom-fields' ) }
						{ ! saving && <span className="nsol-kbd" aria-hidden="true">{ isMac() ? '⌘S' : 'Ctrl+S' }</span> }
					</button>
				</div>
			</div>

			{ notice && (
				<div className={ `notice notice-${ notice.type } inline` } role={ notice.type === 'error' ? 'alert' : 'status' }>
					<p>{ notice.message }</p>
				</div>
			) }

			<div className="nsol-editor__layout">
				<div className="nsol-editor__main">
					<label className="screen-reader-text" htmlFor="nsol-group-title">
						{ __( 'Field group title', 'nsol-custom-fields' ) }
					</label>
					<input
						id="nsol-group-title"
						className="nsol-title"
						type="text"
						placeholder={ __( 'Field group title, e.g. "Hero section"', 'nsol-custom-fields' ) }
						value={ group.title }
						autoFocus={ isNew }
						onChange={ ( e ) => update( { title: e.target.value } ) }
					/>

					<div className="nav-tab-wrapper" role="tablist">
						{ tabs.map( ( t ) => (
							<button
								key={ t.id }
								type="button"
								role="tab"
								id={ `nsol-tab-${ t.id }` }
								aria-controls="nsol-tabpanel"
								aria-selected={ tab === t.id }
								className={ `nav-tab${ tab === t.id ? ' nav-tab-active' : '' }` }
								onClick={ () => setTab( t.id ) }
							>
								{ t.label }
								{ t.count !== undefined && <span className="nsol-tab-count">{ t.count }</span> }
							</button>
						) ) }
					</div>

					<div className="nsol-panel" role="tabpanel" id="nsol-tabpanel" aria-labelledby={ `nsol-tab-${ tab }` }>
						{ tab === 'fields' && <FieldList fields={ group.fields } types={ config.fieldTypes } onChange={ ( fields ) => update( { fields } ) } /> }
						{ tab === 'location' && <LocationEditor location={ group.location } config={ config } onChange={ ( location ) => update( { location } ) } /> }
						{ tab === 'settings' && <GroupSettings group={ group } update={ update } woocommerce={ !! config.woocommerce } /> }
					</div>

					<p className="submit">
						<button type="button" className="button button-primary button-large" disabled={ saving } onClick={ save }>
							{ saving ? __( 'Saving…', 'nsol-custom-fields' ) : __( 'Save Changes', 'nsol-custom-fields' ) }
						</button>
						{ dirty && <span className="nsol-muted"> { __( 'Unsaved changes', 'nsol-custom-fields' ) }</span> }
					</p>
				</div>

				<aside className="nsol-editor__aside" aria-label={ __( 'Summary', 'nsol-custom-fields' ) }>
					<section className="nsol-card">
						<div className="nsol-card__head">
							<h2>{ __( 'Summary', 'nsol-custom-fields' ) }</h2>
							<span className={ `nsol-toggle${ group.active ? ' is-on' : '' }` } style={ { cursor: 'default' } }>
								{ group.active ? __( 'Active', 'nsol-custom-fields' ) : __( 'Inactive', 'nsol-custom-fields' ) }
							</span>
						</div>
						<div className="nsol-card__body">
							<dl className="nsol-summary">
								<div>
									<dt>{ __( 'Fields', 'nsol-custom-fields' ) }</dt>
									<dd>{ sprintf( _n( '%d field', '%d fields', total, 'nsol-custom-fields' ), total ) }</dd>
								</div>
								<div>
									<dt>{ __( 'Shown on', 'nsol-custom-fields' ) }</dt>
									<dd>
										{ where || <span className="nsol-error">{ __( 'Nowhere yet', 'nsol-custom-fields' ) }</span> }{ ' ' }
										<button type="button" className="button-link" onClick={ () => setTab( 'location' ) }>
											{ where ? __( 'Change', 'nsol-custom-fields' ) : __( 'Choose where', 'nsol-custom-fields' ) }
										</button>
									</dd>
								</div>
								{ ! isNew && group.key && (
									<div>
										<dt>{ __( 'Group key', 'nsol-custom-fields' ) }</dt>
										<dd><CopyChip value={ group.key } label={ __( 'Copy group key', 'nsol-custom-fields' ) } /></dd>
									</div>
								) }
							</dl>
						</div>
					</section>
					<section className="nsol-card">
						<div className="nsol-card__head">
							<h2>{ __( 'Use in your theme', 'nsol-custom-fields' ) }</h2>
						</div>
						<div className="nsol-card__body">
							<code className="nsol-snippet">
								<span className="k">echo</span> nsol_get_field( <span className="s">'{ firstName }'</span> );
								{ '\n' }
								<span className="k">nsol_the_group</span>( <span className="s">'{ group.key || 'group_key' }'</span> );
							</code>
							<p className="nsol-tip">{ __( 'Open a field to copy the code for it.', 'nsol-custom-fields' ) }</p>
						</div>
					</section>
				</aside>
			</div>
		</div>
	);
}

function GroupSettings( { group, update, woocommerce } ) {
	const select = ( id, label, key, options, help ) => (
		<div className="nsol-setting">
			<label htmlFor={ id }>{ label }</label>
			<select id={ id } value={ group[ key ] } onChange={ ( e ) => update( { [ key ]: e.target.value } ) }>
				{ options.map( ( [ v, l ] ) => (
					<option key={ v } value={ v }>
						{ l }
					</option>
				) ) }
			</select>
			{ help && <p className="description">{ help }</p> }
		</div>
	);

	return (
		<div className="nsol-group-settings">
			<div className="nsol-setting nsol-span-2">
				<div className="nsol-setting-card">
					<Switch
						id="nsol-group-active"
						checked={ group.active }
						onChange={ ( active ) => update( { active } ) }
						label={ __( 'Active', 'nsol-custom-fields' ) }
						description={ __( 'Inactive groups are kept but not shown on any edit screen.', 'nsol-custom-fields' ) }
					/>
				</div>
			</div>
			{ select( 'nsol-position', __( 'Position', 'nsol-custom-fields' ), 'position', [
				[ 'normal', __( 'Normal (below content)', 'nsol-custom-fields' ) ],
				[ 'side', __( 'Side', 'nsol-custom-fields' ) ],
			], __( 'Where the box sits on the edit screen.', 'nsol-custom-fields' ) ) }
			{ select( 'nsol-style', __( 'Style', 'nsol-custom-fields' ), 'style', [
				[ 'default', __( 'Standard (WP metabox)', 'nsol-custom-fields' ) ],
				[ 'seamless', __( 'Seamless (no metabox)', 'nsol-custom-fields' ) ],
			], __( 'Seamless shows the fields without a box around them.', 'nsol-custom-fields' ) ) }
			{ select( 'nsol-label-placement', __( 'Label placement', 'nsol-custom-fields' ), 'label_placement', [
				[ 'top', __( 'Top aligned', 'nsol-custom-fields' ) ],
				[ 'left', __( 'Left aligned', 'nsol-custom-fields' ) ],
			] ) }
			{ select( 'nsol-instruction-placement', __( 'Instruction placement', 'nsol-custom-fields' ), 'instruction_placement', [
				[ 'label', __( 'Below labels', 'nsol-custom-fields' ) ],
				[ 'field', __( 'Below fields', 'nsol-custom-fields' ) ],
			] ) }
			{ woocommerce && (
				<>
					{ select( 'nsol-wc-panel', __( 'WooCommerce: product screen', 'nsol-custom-fields' ), 'wc_panel', [
						[ 'metabox', __( 'Box below the editor', 'nsol-custom-fields' ) ],
						[ 'general', __( 'Product data: General tab', 'nsol-custom-fields' ) ],
						[ 'pricing', __( 'Product data: General tab, under the prices', 'nsol-custom-fields' ) ],
						[ 'inventory', __( 'Product data: Inventory tab', 'nsol-custom-fields' ) ],
						[ 'shipping', __( 'Product data: Shipping tab', 'nsol-custom-fields' ) ],
						[ 'advanced', __( 'Product data: Advanced tab', 'nsol-custom-fields' ) ],
						[ 'tab', __( 'Product data: its own tab', 'nsol-custom-fields' ) ],
					] ) }
					{ select( 'nsol-wc-output', __( 'WooCommerce: show on the product page', 'nsol-custom-fields' ), 'wc_output', [
						[ 'none', __( 'Do not show (use the template functions)', 'nsol-custom-fields' ) ],
						[ 'additional_information', __( 'Additional information table', 'nsol-custom-fields' ) ],
						[ 'tab', __( 'Its own product tab', 'nsol-custom-fields' ) ],
						[ 'after_summary', __( 'After the product summary', 'nsol-custom-fields' ) ],
						[ 'after_cart', __( 'After the add to cart button', 'nsol-custom-fields' ) ],
					] ) }
				</>
			) }
			<div className="nsol-setting">
				<label htmlFor="nsol-menu-order">{ __( 'Order', 'nsol-custom-fields' ) }</label>
				<input id="nsol-menu-order" type="number" value={ group.menu_order } onChange={ ( e ) => update( { menu_order: parseInt( e.target.value || '0', 10 ) } ) } />
				<p className="description">{ __( 'Groups with a lower number appear first.', 'nsol-custom-fields' ) }</p>
			</div>
			<div className="nsol-setting nsol-span-2">
				<label htmlFor="nsol-description">{ __( 'Description', 'nsol-custom-fields' ) }</label>
				<textarea id="nsol-description" rows={ 3 } value={ group.description } onChange={ ( e ) => update( { description: e.target.value } ) } />
				<p className="description">{ __( 'Shown at the top of the field group on the edit screen.', 'nsol-custom-fields' ) }</p>
			</div>
		</div>
	);
}
