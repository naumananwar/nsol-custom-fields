import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { api } from '../api';
import { PHASE_LABELS, STATUS_LABELS } from '../util';

/**
 * Step 4: drive a run by asking the server for the next slice of work until it says it is finished. Progress is
 * saved on the server after every item, so closing the page loses nothing: the run can be resumed from History.
 */
export default function RunStep( { initial, onFinished } ) {
	const [ run, setRun ] = useState( initial );
	const [ error, setError ] = useState( '' );
	const [ working, setWorking ] = useState( false );
	const stop = useRef( false );
	const live = useRef( true );

	const drive = async ( start ) => {
		stop.current = false;
		setError( '' );
		setWorking( true );
		let current = start;
		let first = true;
		try {
			// A run the server reports as interrupted is not retried by itself (that would hammer a persistent error):
			// the person presses Continue, which is the one step taken when `first` is true.
			while ( live.current && ! stop.current && current.resumable && ( first || current.status !== 'failed' ) ) {
				first = false;
				const next = await api.step( current.id );
				if ( stop.current ) {
					break; // Cancelled while this step was in flight: keep the cancelled state.
				}
				current = next;
				if ( live.current ) {
					setRun( current );
				}
			}
		} catch ( e ) {
			if ( live.current ) {
				setError( e.message || __( 'The server did not answer. The run is saved; you can continue it.', 'nsol-custom-fields' ) );
			}
		}
		if ( live.current ) {
			setWorking( false );
			if ( current.status === 'complete' ) {
				onFinished( current );
			} else if ( current.status === 'failed' && current.error ) {
				setError( current.error );
			}
		}
	};

	useEffect( () => {
		live.current = true;
		drive( initial );
		return () => {
			live.current = false;
		};
	}, [] );

	const cancel = async () => {
		stop.current = true;
		try {
			setRun( await api.cancel( run.id ) );
		} catch ( e ) {
			setError( e.message );
		}
	};

	const percent = run.progress?.percent ?? 0;
	const phase = run.phase ? PHASE_LABELS[ run.phase ] || run.phase : '';
	const interrupted = run.status === 'failed' || ( ! working && run.resumable );

	return (
		<section aria-labelledby="nsol-mig-run">
			<h2 id="nsol-mig-run">{ run.mode === 'dry' ? __( 'Dry run', 'nsol-custom-fields' ) : __( 'Importing', 'nsol-custom-fields' ) }</h2>
			<p>
				{ sprintf( /* translators: 1: run number, 2: status */ __( 'Run #%1$d: %2$s', 'nsol-custom-fields' ), run.id, STATUS_LABELS[ run.status ] || run.status ) }
				{ phase && run.status !== 'complete' ? ` — ${ phase }` : '' }
			</p>
			<div className="nsol-progress" role="progressbar" aria-valuemin={ 0 } aria-valuemax={ 100 } aria-valuenow={ percent } aria-label={ __( 'Migration progress', 'nsol-custom-fields' ) }>
				<div className="nsol-progress__bar" style={ { width: `${ percent }%` } } />
			</div>
			<p role="status" aria-live="polite">{ percent }%</p>

			{ error && <p role="alert" className="notice notice-error inline">{ error }</p> }
			{ run.status === 'cancelled' && <p role="status" className="notice notice-warning inline">{ __( 'This run was cancelled. What it already did can be rolled back from History.', 'nsol-custom-fields' ) }</p> }

			<p className="submit">
				{ working && <button type="button" className="button" onClick={ cancel }>{ __( 'Cancel', 'nsol-custom-fields' ) }</button> }
				{ ! working && interrupted && run.status !== 'cancelled' && (
					<button type="button" className="button button-primary" onClick={ () => drive( run ) }>{ __( 'Continue', 'nsol-custom-fields' ) }</button>
				) }
			</p>
		</section>
	);
}
