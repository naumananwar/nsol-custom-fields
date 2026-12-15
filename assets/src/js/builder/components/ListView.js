import { useState, useEffect } from '@wordpress/element';
import { __, sprintf, _n } from '@wordpress/i18n';
import { api } from '../api';
import { moveItem, summarizeLocation } from '../util';
import { useDragSort } from '../useDragSort';
import { CopyChip } from './ui';

export default function ListView( { config, navigate } ) {
	const [ groups, setGroups ] = useState( null );
	const [ notice, setNotice ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ query, setQuery ] = useState( '' );
	const [ filter, setFilter ] = useState( 'all' );

	const load = () =>
		api.list()
			.then( setGroups )
			.catch( ( e ) => setNotice( { type: 'error', message: e.message } ) );

	useEffect( () => {
		load();
	}, [] );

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

	const move = ( from, to ) => {
		const next = moveItem( groups, from, to );
		if ( next === groups ) {
			return;
		}
		setGroups( next ); // Optimistic; reload on failure.
		api.reorder( next.map( ( g ) => g.id ) ).catch( ( e ) => {
			setNotice( { type: 'error', message: e.message } );
			load();
		} );
	};

	const { handleProps, rowProps, overIndex } = useDragSort( move );

	if ( groups === null ) {
		return notice ? <div className="notice notice-error"><p>{ notice.message }</p></div> : <p className="nsol-muted">{ __( 'Loading…', 'nsol-custom-fields' ) }</p>;
	}

	const counts = { all: groups.length, active: groups.filter( ( g ) => g.active ).length };
	counts.inactive = counts.all - counts.active;
	const q = query.trim().toLowerCase();
	const visible = groups
		.map( ( g, i ) => ( { g, i } ) )
		.filter( ( { g } ) => filter === 'all' || ( filter === 'active' ? g.active : ! g.active ) )
		.filter( ( { g } ) => ! q || `${ g.title } ${ g.key } ${ g.description || '' }`.toLowerCase().includes( q ) );
	// Reordering only makes sense on the full, unfiltered list.
	const canSort = filter === 'all' && ! q;
	const filters = [
		[ 'all', __( 'All', 'nsol-custom-fields' ) ],
		[ 'active', __( 'Active', 'nsol-custom-fields' ) ],
		[ 'inactive', __( 'Inactive', 'nsol-custom-fields' ) ],
	];

	return (
		<div className="nsol-list">
			<div className="nsol-list__top">
				<h1 className="wp-heading-inline">{ __( 'Field Groups', 'nsol-custom-fields' ) }</h1>
				<button type="button" className="page-title-action" onClick={ () => navigate( 'new' ) }>
					{ __( 'Add New', 'nsol-custom-fields' ) }
				</button>
			</div>

			{ notice && (
				<div className={ `notice notice-${ notice.type } inline is-dismissible` } role={ notice.type === 'error' ? 'alert' : 'status' }>
					<p>{ notice.message }</p>
				</div>
			) }

			{ groups.length === 0 ? (
				<div className="nsol-empty-state">
					<span className="nsol-empty-state__icon"><span className="dashicons dashicons-forms" aria-hidden="true" /></span>
					<h2>{ __( 'Build your first field group', 'nsol-custom-fields' ) }</h2>
					<p>{ __( 'No field groups yet. A field group is a set of fields that appears on the edit screens you choose.', 'nsol-custom-fields' ) }</p>
					<button type="button" className="button button-primary button-hero" onClick={ () => navigate( 'new' ) }>
						{ __( 'Create your first field group', 'nsol-custom-fields' ) }
					</button>
				</div>
			) : (
				<>
					<div className="nsol-list__tools">
						<div className="nsol-filters" role="group" aria-label={ __( 'Filter by status', 'nsol-custom-fields' ) }>
							{ filters.map( ( [ id, label ] ) => (
								<button key={ id } type="button" aria-pressed={ filter === id } onClick={ () => setFilter( id ) }>
									{ label } <span className="count">({ counts[ id ] })</span>
								</button>
							) ) }
						</div>
						<div className="nsol-search">
							<span className="dashicons dashicons-search" aria-hidden="true" />
							<label className="screen-reader-text" htmlFor="nsol-group-search">{ __( 'Search field groups', 'nsol-custom-fields' ) }</label>
							<input id="nsol-group-search" type="search" placeholder={ __( 'Search field groups…', 'nsol-custom-fields' ) } value={ query } onChange={ ( e ) => setQuery( e.target.value ) } />
						</div>
					</div>

					<table className="widefat striped nsol-groups-table">
						<thead>
							<tr>
								<th scope="col" className="nsol-col-handle"><span className="screen-reader-text">{ __( 'Order', 'nsol-custom-fields' ) }</span></th>
								<th scope="col">{ __( 'Title', 'nsol-custom-fields' ) }</th>
								<th scope="col">{ __( 'Fields', 'nsol-custom-fields' ) }</th>
								<th scope="col">{ __( 'Location', 'nsol-custom-fields' ) }</th>
								<th scope="col">{ __( 'Status', 'nsol-custom-fields' ) }</th>
								<th scope="col"><span className="screen-reader-text">{ __( 'Actions', 'nsol-custom-fields' ) }</span></th>
							</tr>
						</thead>
						<tbody>
							{ visible.length === 0 && (
								<tr>
									<td colSpan={ 6 } className="nsol-muted" style={ { textAlign: 'center', padding: '28px' } }>
										{ __( 'No field groups match.', 'nsol-custom-fields' ) }{ ' ' }
										<button type="button" className="button-link" onClick={ () => { setQuery( '' ); setFilter( 'all' ); } }>
											{ __( 'Clear filters', 'nsol-custom-fields' ) }
										</button>
									</td>
								</tr>
							) }
							{ visible.map( ( { g, i } ) => {
								const where = summarizeLocation( g.location, config.locationParams );
								return (
									<tr key={ g.id } { ...( canSort ? rowProps( i ) : {} ) } className={ overIndex === i ? 'is-drop-target' : '' }>
										<td className="nsol-col-handle">
											{ canSort && (
												<>
													<span className="nsol-handle dashicons dashicons-move" role="img" aria-label={ __( 'Drag to reorder', 'nsol-custom-fields' ) } title={ __( 'Drag to reorder', 'nsol-custom-fields' ) } { ...handleProps( i ) } />
													<span className="nsol-moves">
														<button type="button" className="button-link" disabled={ i === 0 } onClick={ () => move( i, i - 1 ) } aria-label={ __( 'Move up', 'nsol-custom-fields' ) }>↑</button>
														<button type="button" className="button-link" disabled={ i === groups.length - 1 } onClick={ () => move( i, i + 1 ) } aria-label={ __( 'Move down', 'nsol-custom-fields' ) }>↓</button>
													</span>
												</>
											) }
										</td>
										<td>
											<div className="nsol-group-cell">
												<button type="button" className="button-link nsol-group-title" onClick={ () => navigate( g.id ) }>
													{ g.title || __( '(no title)', 'nsol-custom-fields' ) }
												</button>
												{ g.description && <span className="nsol-group-desc">{ g.description }</span> }
												{ g.key && <span><CopyChip value={ g.key } label={ __( 'Copy group key', 'nsol-custom-fields' ) } /></span> }
											</div>
										</td>
										<td>{ sprintf( _n( '%d field', '%d fields', g.fieldCount, 'nsol-custom-fields' ), g.fieldCount ) }</td>
										<td className="nsol-muted">
											{ where ? (
												<span className="nsol-pill"><span className="dashicons dashicons-location" aria-hidden="true" />{ where }</span>
											) : (
												<span className="nsol-pill" style={ { color: 'var(--nsol-warning)' } }>{ __( 'Not shown anywhere', 'nsol-custom-fields' ) }</span>
											) }
										</td>
										<td>
											<button
												type="button"
												className={ `nsol-toggle${ g.active ? ' is-on' : '' }` }
												role="switch"
												aria-checked={ g.active }
												aria-label={ sprintf( /* translators: %s: group title */ __( 'Active: %s', 'nsol-custom-fields' ), g.title ) }
												disabled={ busy }
												onClick={ () => run( () => api.setActive( g.id, ! g.active ) ) }
											>
												{ g.active ? __( 'Active', 'nsol-custom-fields' ) : __( 'Inactive', 'nsol-custom-fields' ) }
											</button>
										</td>
										<td className="nsol-actions">
											<button type="button" className="button-link" onClick={ () => navigate( g.id ) }>{ __( 'Edit', 'nsol-custom-fields' ) }</button>
											<span className="nsol-sep" aria-hidden="true">|</span>
											<button type="button" className="button-link" disabled={ busy } onClick={ () => run( () => api.duplicate( g.id ), __( 'Field group duplicated (inactive).', 'nsol-custom-fields' ) ) }>
												{ __( 'Duplicate', 'nsol-custom-fields' ) }
											</button>
											<span className="nsol-sep" aria-hidden="true">|</span>
											<button
												type="button"
												className="button-link button-link-delete"
												disabled={ busy }
												onClick={ () => {
													// eslint-disable-next-line no-alert
													if ( window.confirm( sprintf( __( 'Permanently delete "%s" and its fields? Values saved on posts are kept. This cannot be undone.', 'nsol-custom-fields' ), g.title ) ) ) {
														run( () => api.remove( g.id ), __( 'Field group deleted.', 'nsol-custom-fields' ) );
													}
												} }
											>
												{ __( 'Delete', 'nsol-custom-fields' ) }
											</button>
										</td>
									</tr>
								);
							} ) }
						</tbody>
					</table>
					<p className="nsol-list__foot">
						{ canSort
							? __( 'Drag rows to change the order groups appear in on edit screens.', 'nsol-custom-fields' )
							: __( 'Clear the search and filter to reorder groups.', 'nsol-custom-fields' ) }
					</p>
				</>
			) }
		</div>
	);
}
