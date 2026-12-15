import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { ACTION_LABELS } from '../util';

function Badge( { action } ) {
	return <span className={ `nsol-action nsol-action--${ action }` }>{ ACTION_LABELS[ action ] || action }</span>;
}

function Details( { item } ) {
	const notes = item.notes || [];
	const unsupported = item.unsupported || [];
	if ( ! notes.length && ! unsupported.length && ! ( item.collisions && Object.keys( item.collisions ).length ) ) {
		return null;
	}
	return (
		<details>
			<summary>{ sprintf( /* translators: %d: number of things to check */ __( '%d to check', 'nsol-custom-fields' ), notes.length ) }</summary>
			{ unsupported.length > 0 && (
				<>
					<p><strong>{ __( 'Field types this plugin does not have (left out; their saved values are untouched):', 'nsol-custom-fields' ) }</strong></p>
					<ul>
						{ unsupported.map( ( u ) => <li key={ u.key }>{ u.label } ({ u.name }) — { u.type }</li> ) }
					</ul>
				</>
			) }
			{ notes.length > 0 && (
				<ul className="nsol-notes">
					{ notes.map( ( n, i ) => <li key={ i }>{ n }</li> ) }
				</ul>
			) }
		</details>
	);
}

function count( items, action ) {
	return items.filter( ( i ) => i.action === action ).length;
}

/** Step 3: exactly what would happen, validated, with nothing written. */
export default function PreviewStep( { preview, busy, error, onBack, onDryRun, onStartLive } ) {
	const [ backup, setBackup ] = useState( false );
	const groups = [ ...( preview.plan.groups || [] ), ...( preview.plan.fields || [] ) ];
	const defs = [ [ 'post_types', __( 'Post types', 'nsol-custom-fields' ) ], [ 'taxonomies', __( 'Taxonomies', 'nsol-custom-fields' ) ], [ 'options_pages', __( 'Options pages', 'nsol-custom-fields' ) ] ].filter( ( [ k ] ) => ( preview.plan[ k ] || [] ).length );
	const failing = groups.filter( ( g ) => g.action === 'fail' ).length + defs.reduce( ( n, [ k ] ) => n + count( preview.plan[ k ], 'fail' ), 0 );
	const nothing = groups.length === 0 && defs.length === 0 && ! preview.operations.some( ( o ) => [ 'options_data', 'data', 'repair' ].includes( o ) );

	return (
		<section aria-labelledby="nsol-mig-preview">
			<h2 id="nsol-mig-preview">{ __( 'Preview', 'nsol-custom-fields' ) }</h2>
			<p className="nsol-muted">{ __( 'Nothing has been changed. This is what an import with your choices would do, checked with the same rules a real import uses.', 'nsol-custom-fields' ) }</p>

			<p>
				{ sprintf(
					/* translators: 1: groups, 2: fields, 3: post types, 4: taxonomies, 5: options pages */
					__( 'The source has %1$d field groups with %2$d fields, %3$d post types, %4$d taxonomies and %5$d options pages.', 'nsol-custom-fields' ),
					preview.source_counts.groups, preview.source_counts.fields, preview.source_counts.post_types, preview.source_counts.taxonomies, preview.source_counts.options_pages
				) }
			</p>
			{ preview.notes.length > 0 && <ul className="nsol-notes">{ preview.notes.map( ( n, i ) => <li key={ i }>{ n }</li> ) }</ul> }
			{ failing > 0 && <p role="alert" className="notice notice-warning inline">{ sprintf( /* translators: %d: number of items that cannot be imported */ __( '%d item(s) cannot be imported as they are. The reason is shown next to each; the rest can still be imported.', 'nsol-custom-fields' ), failing ) }</p> }
			{ nothing && <p role="alert" className="notice notice-warning inline">{ __( 'Nothing matches your choices.', 'nsol-custom-fields' ) }</p> }

			{ groups.length > 0 && (
				<>
					<h3>{ sprintf( /* translators: 1: create, 2: update, 3: copy, 4: skip, 5: fail */ __( 'Field groups: %1$d to create, %2$d to update, %3$d to copy, %4$d to skip, %5$d that cannot be imported', 'nsol-custom-fields' ), count( groups, 'create' ), count( groups, 'update' ), count( groups, 'duplicate' ), count( groups, 'skip' ), count( groups, 'fail' ) ) }</h3>
					<table className="widefat striped nsol-mig-table">
						<caption className="screen-reader-text">{ __( 'Field groups', 'nsol-custom-fields' ) }</caption>
						<thead>
							<tr>
								<th scope="col">{ __( 'Group', 'nsol-custom-fields' ) }</th>
								<th scope="col">{ __( 'What happens', 'nsol-custom-fields' ) }</th>
								<th scope="col">{ __( 'Fields', 'nsol-custom-fields' ) }</th>
								<th scope="col">{ __( 'Check', 'nsol-custom-fields' ) }</th>
							</tr>
						</thead>
						<tbody>
							{ groups.map( ( g, i ) => (
								<tr key={ `${ g.key }-${ i }` }>
									<td><strong>{ g.title || g.key }</strong><br /><code>{ g.key }</code></td>
									<td><Badge action={ g.action } />{ g.reason ? <div className="nsol-muted">{ g.reason }</div> : null }</td>
									<td>{ g.fields_mapped } / { g.fields_source }</td>
									<td><Details item={ g } /></td>
								</tr>
							) ) }
						</tbody>
					</table>
				</>
			) }

			{ defs.map( ( [ list, title ] ) => (
				<div key={ list }>
					<h3>{ title }</h3>
					<table className="widefat striped nsol-mig-table">
						<caption className="screen-reader-text">{ title }</caption>
						<thead>
							<tr><th scope="col">{ __( 'Name', 'nsol-custom-fields' ) }</th><th scope="col">{ __( 'What happens', 'nsol-custom-fields' ) }</th><th scope="col">{ __( 'Check', 'nsol-custom-fields' ) }</th></tr>
						</thead>
						<tbody>
							{ preview.plan[ list ].map( ( d ) => (
								<tr key={ d.identifier }>
									<td><strong>{ d.title }</strong><br /><code>{ d.identifier }</code></td>
									<td><Badge action={ d.action } />{ d.reason ? <div className="nsol-muted">{ d.reason }</div> : null }</td>
									<td><Details item={ d } /></td>
								</tr>
							) ) }
						</tbody>
					</table>
				</div>
			) ) }

			{ error && <p role="alert" className="notice notice-error inline">{ error }</p> }

			<div className="nsol-backup">
				<label>
					<input type="checkbox" checked={ backup } onChange={ ( e ) => setBackup( e.target.checked ) } />{ ' ' }
					{ __( 'I have a database backup (needed for a real import; a dry run does not need one).', 'nsol-custom-fields' ) }
				</label>
			</div>

			<p className="submit">
				<button type="button" className="button" onClick={ onBack } disabled={ busy }>{ __( 'Back', 'nsol-custom-fields' ) }</button>{ ' ' }
				<button type="button" className="button" onClick={ onDryRun } disabled={ busy || nothing }>{ __( 'Run as a dry run (changes nothing)', 'nsol-custom-fields' ) }</button>{ ' ' }
				<button type="button" className="button button-primary" onClick={ () => onStartLive( backup ) } disabled={ busy || ! backup || nothing }>{ __( 'Import now', 'nsol-custom-fields' ) }</button>
			</p>
		</section>
	);
}
