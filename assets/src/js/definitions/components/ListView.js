import { useState, useEffect } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { api } from '../api';

export default function ListView( { kind, navigate } ) {
	const [ items, setItems ] = useState( null );
	const [ notice, setNotice ] = useState( null );
	const [ busy, setBusy ] = useState( false );

	const load = () =>
		api.list( kind.slug )
			.then( setItems )
			.catch( ( e ) => setNotice( { type: 'error', message: e.message } ) );

	useEffect( () => {
		load();
	}, [ kind.slug ] );

	const run = async ( fn, success ) => {
		setBusy( true );
		setNotice( null );
		try {
			await fn();
			if ( success ) {
				setNotice( { type: 'success', message: success } );
			}
			await load();
		} catch ( e ) {
			setNotice( { type: 'error', message: e.message || __( 'Something went wrong.', 'nsol-custom-fields' ) } );
		} finally {
			setBusy( false );
		}
	};

	if ( items === null ) {
		return notice ? <div className="notice notice-error"><p>{ notice.message }</p></div> : <p>{ __( 'Loading…', 'nsol-custom-fields' ) }</p>;
	}

	return (
		<div className="nsol-list">
			<div className="nsol-list__top">
				<h1 className="wp-heading-inline">{ kind.plural }</h1>
				<button type="button" className="page-title-action" onClick={ () => navigate( 'new' ) }>
					{ __( 'Add New', 'nsol-custom-fields' ) }
				</button>
			</div>

			{ notice && (
				<div className={ `notice notice-${ notice.type } inline` } role={ notice.type === 'error' ? 'alert' : 'status' }>
					<p>{ notice.message }</p>
				</div>
			) }

			{ items.length === 0 ? (
				<div className="nsol-empty-state">
					<span className="nsol-empty-state__icon"><span className={ `dashicons ${ kind.icon || 'dashicons-admin-post' }` } aria-hidden="true" /></span>
					<p>{ sprintf( __( 'No %s defined yet.', 'nsol-custom-fields' ), kind.plural.toLowerCase() ) }</p>
					<button type="button" className="button button-primary button-hero" onClick={ () => navigate( 'new' ) }>
						{ sprintf( __( 'Create your first %s', 'nsol-custom-fields' ), kind.label.toLowerCase() ) }
					</button>
				</div>
			) : (
				<table className="widefat striped nsol-groups-table">
					<thead>
						<tr>
							<th scope="col">{ __( 'Name', 'nsol-custom-fields' ) }</th>
							<th scope="col">{ __( 'Identifier', 'nsol-custom-fields' ) }</th>
							<th scope="col">{ __( 'Source', 'nsol-custom-fields' ) }</th>
							<th scope="col">{ __( 'Status', 'nsol-custom-fields' ) }</th>
							<th scope="col">{ __( 'Actions', 'nsol-custom-fields' ) }</th>
						</tr>
					</thead>
					<tbody>
						{ items.map( ( item ) => {
							const stored = item.source === 'db';
							return (
								<tr key={ `${ item.source }-${ item.identifier }` }>
									<td>
										{ stored ? (
											<button type="button" className="button-link nsol-group-title" onClick={ () => navigate( item.id ) }>
												{ item.title || item.identifier }
											</button>
										) : (
											<strong>{ item.title || item.identifier }</strong>
										) }
									</td>
									<td><code>{ item.identifier }</code></td>
									<td>
										<span className="nsol-badge">
											{ stored ? __( 'Admin', 'nsol-custom-fields' ) : item.source === 'json' ? __( 'block.json', 'nsol-custom-fields' ) : __( 'Code', 'nsol-custom-fields' ) }
										</span>
									</td>
									<td>
										{ stored ? (
											<button type="button" className={ `nsol-toggle${ item.active ? ' is-on' : '' }` } role="switch" aria-checked={ item.active } disabled={ busy } onClick={ () => run( () => api.setActive( kind.slug, item.id, ! item.active ) ) }>
												{ item.active ? __( 'Active', 'nsol-custom-fields' ) : __( 'Inactive', 'nsol-custom-fields' ) }
											</button>
										) : (
											<span className="nsol-muted">{ __( 'Registered in code', 'nsol-custom-fields' ) }</span>
										) }
									</td>
									<td className="nsol-actions">
										{ stored && (
											<>
												<button type="button" className="button-link" onClick={ () => navigate( item.id ) }>{ __( 'Edit', 'nsol-custom-fields' ) }</button>
												{ ' | ' }
												<button type="button" className="button-link" disabled={ busy } onClick={ () => run( () => api.duplicate( kind.slug, item.id ), __( 'Duplicated (inactive).', 'nsol-custom-fields' ) ) }>
													{ __( 'Duplicate', 'nsol-custom-fields' ) }
												</button>
												{ ' | ' }
												<button
													type="button"
													className="button-link button-link-delete"
													disabled={ busy }
													onClick={ () => {
														// eslint-disable-next-line no-alert
														if ( window.confirm( sprintf( __( 'Delete "%s"? Content that already uses it is kept, but it stops being registered. This cannot be undone.', 'nsol-custom-fields' ), item.title || item.identifier ) ) ) {
															run( () => api.remove( kind.slug, item.id ), __( 'Deleted.', 'nsol-custom-fields' ) );
														}
													} }
												>
													{ __( 'Delete', 'nsol-custom-fields' ) }
												</button>
											</>
										) }
									</td>
								</tr>
							);
						} ) }
					</tbody>
				</table>
			) }
		</div>
	);
}
