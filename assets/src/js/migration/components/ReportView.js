import { __, sprintf } from '@wordpress/i18n';
import { ACTION_LABELS, formatDate } from '../util';

function Table( { caption, head, rows, empty } ) {
	if ( ! rows.length ) {
		return empty ? <p className="nsol-muted">{ empty }</p> : null;
	}
	return (
		<table className="widefat striped nsol-mig-table">
			<caption className="screen-reader-text">{ caption }</caption>
			<thead>
				<tr>{ head.map( ( h ) => <th key={ h } scope="col">{ h }</th> ) }</tr>
			</thead>
			<tbody>{ rows }</tbody>
		</table>
	);
}

/** The migration report with the verification comparisons. */
export default function ReportView( { run, onRollback, onNew, rolling } ) {
	const report = run.report || {};
	const live = run.mode === 'live';
	const comparisons = report.comparisons || [];
	const groups = report.groups || [];
	const canRollback = live && [ 'complete', 'failed', 'cancelled' ].includes( run.status );

	const download = () => {
		const blob = new Blob( [ JSON.stringify( report, null, 2 ) ], { type: 'application/json' } );
		const url = URL.createObjectURL( blob );
		const a = document.createElement( 'a' );
		a.href = url;
		a.download = `nsol-migration-report-${ run.id }.json`;
		document.body.appendChild( a );
		a.click();
		a.remove();
		URL.revokeObjectURL( url );
	};

	return (
		<section aria-labelledby="nsol-mig-report">
			<h2 id="nsol-mig-report">{ sprintf( /* translators: %d: run number */ __( 'Report for run #%d', 'nsol-custom-fields' ), run.id ) }</h2>
			<p className="nsol-muted">
				{ live ? __( 'Real import', 'nsol-custom-fields' ) : __( 'Dry run: nothing was changed', 'nsol-custom-fields' ) }
				{ report.run?.finished_at ? ` · ${ formatDate( report.run.finished_at ) }` : '' }
				{ report.run?.seconds != null ? ` · ${ sprintf( /* translators: %d: seconds */ __( '%d s', 'nsol-custom-fields' ), report.run.seconds ) }` : '' }
			</p>
			{ run.status === 'rolled_back' && <p role="status" className="notice notice-warning inline">{ __( 'This run was rolled back. What it created was removed and what it changed was restored.', 'nsol-custom-fields' ) }</p> }

			<p className={ `notice inline ${ report.verified ? 'notice-success' : 'notice-warning' }` } role="status">
				<strong>{ report.verified ? __( 'Verification passed: every group was accounted for and nothing failed.', 'nsol-custom-fields' ) : __( 'Verification found things to look at (below).', 'nsol-custom-fields' ) }</strong>
			</p>

			<h3>{ __( 'Verification', 'nsol-custom-fields' ) }</h3>
			<Table
				caption={ __( 'Original compared with imported', 'nsol-custom-fields' ) }
				head={ [ __( 'Compared', 'nsol-custom-fields' ), __( 'In ACF', 'nsol-custom-fields' ), live ? __( 'Imported', 'nsol-custom-fields' ) : __( 'Would import', 'nsol-custom-fields' ), __( 'Result', 'nsol-custom-fields' ), __( 'Note', 'nsol-custom-fields' ) ] }
				rows={ comparisons.map( ( c ) => (
					<tr key={ c.label }>
						<th scope="row">{ c.label }</th>
						<td>{ c.original }</td>
						<td>{ c.imported }</td>
						<td><span className={ c.ok ? 'nsol-ok' : 'nsol-check' } aria-label={ c.ok ? __( 'OK', 'nsol-custom-fields' ) : __( 'Needs a look', 'nsol-custom-fields' ) }>{ c.ok ? '✓' : '!' }</span></td>
						<td className="nsol-muted">{ c.note }</td>
					</tr>
				) ) }
			/>

			<h3>{ __( 'Field groups', 'nsol-custom-fields' ) }</h3>
			<Table
				caption={ __( 'Field groups', 'nsol-custom-fields' ) }
				head={ [ __( 'Group', 'nsol-custom-fields' ), __( 'Result', 'nsol-custom-fields' ), __( 'Fields imported', 'nsol-custom-fields' ), __( 'Left out', 'nsol-custom-fields' ) ] }
				empty={ __( 'No field groups were part of this run.', 'nsol-custom-fields' ) }
				rows={ groups.map( ( g, i ) => (
					<tr key={ `${ g.key }-${ i }` }>
						<td><strong>{ g.title || g.key }</strong><br /><code>{ g.new_key || g.key }</code></td>
						<td><span className={ `nsol-action nsol-action--${ g.outcome }` }>{ ACTION_LABELS[ g.outcome ] || g.outcome }</span>{ g.message ? <div className="nsol-muted">{ g.message }</div> : null }</td>
						<td>{ g.fields_imported } / { g.fields_source }</td>
						<td>{ g.unsupported ? sprintf( /* translators: %d: number of fields */ __( '%d unsupported', 'nsol-custom-fields' ), g.unsupported ) : '—' }</td>
					</tr>
				) ) }
			/>

			{ Object.entries( report.definitions || {} ).map( ( [ list, rows ] ) => (
				<div key={ list }>
					<h3>{ { post_types: __( 'Post types', 'nsol-custom-fields' ), taxonomies: __( 'Taxonomies', 'nsol-custom-fields' ), options_pages: __( 'Options pages', 'nsol-custom-fields' ) }[ list ] }</h3>
					<Table caption={ list } head={ [ __( 'Name', 'nsol-custom-fields' ), __( 'Result', 'nsol-custom-fields' ) ] } rows={ rows.map( ( d ) => (
						<tr key={ d.identifier }><td><strong>{ d.title }</strong><br /><code>{ d.identifier }</code></td><td><span className={ `nsol-action nsol-action--${ d.outcome }` }>{ ACTION_LABELS[ d.outcome ] || d.outcome }</span>{ d.message ? <div className="nsol-muted">{ d.message }</div> : null }</td></tr>
					) ) } />
				</div>
			) ) }

			{ ( report.failed || [] ).length > 0 && (
				<>
					<h3>{ __( 'Failed records', 'nsol-custom-fields' ) }</h3>
					<ul className="nsol-notes">{ report.failed.map( ( f, i ) => <li key={ i }><strong>{ f.title || f.id }</strong> ({ f.kind }): { f.reason }</li> ) }</ul>
				</>
			) }

			{ ( report.unsupported || [] ).length > 0 && (
				<>
					<h3>{ __( 'Unsupported field types', 'nsol-custom-fields' ) }</h3>
					<p className="nsol-muted">{ __( 'These fields were left out. Their saved values were not touched.', 'nsol-custom-fields' ) }</p>
					<ul>{ report.unsupported.map( ( u, i ) => <li key={ i }>{ u.label } ({ u.name }) — <code>{ u.type }</code> — { u.group }</li> ) }</ul>
				</>
			) }

			{ report.data && Object.keys( report.data.stores || {} ).length > 0 && (
				<>
					<h3>{ __( 'Existing data', 'nsol-custom-fields' ) }</h3>
					<Table
						caption={ __( 'Existing data', 'nsol-custom-fields' ) }
						head={ [ __( 'Stored in', 'nsol-custom-fields' ), __( 'Objects', 'nsol-custom-fields' ), __( 'Stored fields', 'nsol-custom-fields' ), __( 'With a definition', 'nsol-custom-fields' ), __( 'Without', 'nsol-custom-fields' ), __( 'Problems', 'nsol-custom-fields' ) ] }
						rows={ Object.entries( report.data.stores ).map( ( [ store, s ] ) => (
							<tr key={ store }><th scope="row">{ store }</th><td>{ s.objects }</td><td>{ s.refs }</td><td>{ s.recognized }</td><td>{ s.unrecognized }</td><td>{ s.warnings }</td></tr>
						) ) }
					/>
					{ report.data.repaired_references > 0 && <p>{ sprintf( /* translators: %d: number of references */ __( '%d missing field reference(s) were %s.', 'nsol-custom-fields' ), report.data.repaired_references, live ? __( 'added', 'nsol-custom-fields' ) : __( 'found (not added in a dry run)', 'nsol-custom-fields' ) ) }</p> }
					{ report.data.warnings.length > 0 && (
						<>
							<h4>{ __( 'Values that point at something that no longer exists', 'nsol-custom-fields' ) }</h4>
							<ul className="nsol-notes">{ report.data.warnings.map( ( w, i ) => <li key={ i }>{ w.store } #{ w.object } <code>{ w.field }</code>: { w.problem }</li> ) }</ul>
						</>
					) }
					{ Object.keys( report.data.unknown_keys || {} ).length > 0 && (
						<>
							<h4>{ __( 'Field keys with no definition here', 'nsol-custom-fields' ) }</h4>
							<p className="nsol-muted">{ __( 'Values exist for these ACF fields but no imported group defines them (they belong to groups you did not import, or fields that were deleted in ACF).', 'nsol-custom-fields' ) }</p>
							<ul>{ Object.entries( report.data.unknown_keys ).map( ( [ k, n ] ) => <li key={ k }><code>{ k }</code> × { n }</li> ) }</ul>
						</>
					) }
				</>
			) }

			{ Object.keys( report.data?.options || {} ).length > 0 && (
				<>
					<h3>{ __( 'Options page values', 'nsol-custom-fields' ) }</h3>
					<Table
						caption={ __( 'Options page values', 'nsol-custom-fields' ) }
						head={ [ __( 'Field', 'nsol-custom-fields' ), __( 'Result', 'nsol-custom-fields' ), __( 'Rows', 'nsol-custom-fields' ), __( 'Copied', 'nsol-custom-fields' ) ] }
						rows={ Object.entries( report.data.options ).map( ( [ name, o ] ) => <tr key={ name }><td><code>{ name }</code></td><td>{ o.status }</td><td>{ o.rows }</td><td>{ o.copied }</td></tr> ) }
					/>
				</>
			) }

			{ ( report.notes || [] ).length > 0 && (
				<details>
					<summary>{ sprintf( /* translators: %d: number of notes */ __( 'Settings that could not be carried over (%d)', 'nsol-custom-fields' ), report.notes.length ) }</summary>
					<ul className="nsol-notes">{ report.notes.map( ( n, i ) => <li key={ i }><strong>{ n.group }</strong>: { n.note }</li> ) }</ul>
				</details>
			) }

			<p className="submit">
				<button type="button" className="button" onClick={ download }>{ __( 'Download the report (JSON)', 'nsol-custom-fields' ) }</button>{ ' ' }
				{ canRollback && <button type="button" className="button" disabled={ rolling } onClick={ onRollback }>{ __( 'Roll back this import', 'nsol-custom-fields' ) }</button> }{ ' ' }
				<button type="button" className="button button-primary" onClick={ onNew }>{ __( 'Start another', 'nsol-custom-fields' ) }</button>
			</p>
		</section>
	);
}
