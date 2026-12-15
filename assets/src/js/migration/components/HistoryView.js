import { __, sprintf } from '@wordpress/i18n';
import { STATUS_LABELS, formatDate } from '../util';

/** Every run, with what can be done to it. */
export default function HistoryView( { runs, busyId, error, onOpen, onResume, onRollback, onRemove } ) {
	if ( runs === null ) {
		return <p role="status">{ __( 'Loading…', 'nsol-custom-fields' ) }</p>;
	}
	return (
		<section aria-labelledby="nsol-mig-history">
			<h2 id="nsol-mig-history">{ __( 'Import history', 'nsol-custom-fields' ) }</h2>
			{ error && <p role="alert" className="notice notice-error inline">{ error }</p> }
			{ runs.length === 0 ? (
				<p className="nsol-muted">{ __( 'No migration has been run.', 'nsol-custom-fields' ) }</p>
			) : (
				<table className="widefat striped nsol-mig-table">
					<caption className="screen-reader-text">{ __( 'Migration runs', 'nsol-custom-fields' ) }</caption>
					<thead>
						<tr>
							<th scope="col">{ __( 'Run', 'nsol-custom-fields' ) }</th>
							<th scope="col">{ __( 'Type', 'nsol-custom-fields' ) }</th>
							<th scope="col">{ __( 'Status', 'nsol-custom-fields' ) }</th>
							<th scope="col">{ __( 'Result', 'nsol-custom-fields' ) }</th>
							<th scope="col">{ __( 'When', 'nsol-custom-fields' ) }</th>
							<th scope="col">{ __( 'Actions', 'nsol-custom-fields' ) }</th>
						</tr>
					</thead>
					<tbody>
						{ runs.map( ( r ) => {
							const resumable = [ 'pending', 'running', 'failed' ].includes( r.status );
							const canRollback = r.mode === 'live' && [ 'complete', 'failed', 'cancelled' ].includes( r.status );
							return (
								<tr key={ r.id }>
									<th scope="row">#{ r.id }</th>
									<td>{ r.mode === 'dry' ? __( 'Dry run', 'nsol-custom-fields' ) : __( 'Import', 'nsol-custom-fields' ) }<br /><span className="nsol-muted">{ r.source }</span></td>
									<td>{ STATUS_LABELS[ r.status ] || r.status }</td>
									<td>{ sprintf( /* translators: 1: groups imported, 2: skipped, 3: failed */ __( '%1$d groups, %2$d skipped, %3$d failed', 'nsol-custom-fields' ), r.counts.groups || 0, r.counts.skipped || 0, r.counts.failed || 0 ) }</td>
									<td>{ formatDate( r.updated_at ) }</td>
									<td>
										<button type="button" className="button-link" onClick={ () => onOpen( r.id ) }>{ r.status === 'complete' || r.status === 'rolled_back' ? __( 'Report', 'nsol-custom-fields' ) : __( 'Open', 'nsol-custom-fields' ) }</button>
										{ resumable && <> · <button type="button" className="button-link" disabled={ busyId === r.id } onClick={ () => onResume( r.id ) }>{ __( 'Resume', 'nsol-custom-fields' ) }</button></> }
										{ canRollback && <> · <button type="button" className="button-link" disabled={ busyId === r.id } onClick={ () => onRollback( r.id ) }>{ __( 'Roll back', 'nsol-custom-fields' ) }</button></> }
										{ r.status !== 'running' && <> · <button type="button" className="button-link button-link-delete" disabled={ busyId === r.id } onClick={ () => onRemove( r.id ) }>{ __( 'Forget', 'nsol-custom-fields' ) }</button></> }
									</td>
								</tr>
							);
						} ) }
					</tbody>
				</table>
			) }
		</section>
	);
}
