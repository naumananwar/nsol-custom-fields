import { useState, useEffect, useRef } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { api } from './api';
import { buildRequest, PRESETS } from './util';
import OverviewStep from './components/OverviewStep';
import ChooseStep from './components/ChooseStep';
import PreviewStep from './components/PreviewStep';
import RunStep from './components/RunStep';
import ReportView from './components/ReportView';
import HistoryView from './components/HistoryView';

export const initialChoices = () => ( {
	sources: [ 'database' ],
	jsonText: '',
	operations: PRESETS[ 0 ].operations,
	conflict: 'skip',
	repair: false,
	selectAllGroups: true,
	selectedGroups: [],
	selectedFields: [],
	targetGroup: '',
	newGroupTitle: '',
	selectedPostTypes: null,
	selectedTaxonomies: null,
	selectedOptionsPages: null,
} );

export default function App() {
	const [ status, setStatus ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ tab, setTab ] = useState( 'migrate' );
	const [ step, setStep ] = useState( 'overview' );
	const [ choices, setChoices ] = useState( initialChoices );
	const [ inspected, setInspected ] = useState( null );
	const [ inspecting, setInspecting ] = useState( false );
	const [ inspectError, setInspectError ] = useState( '' );
	const [ preview, setPreview ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ actionError, setActionError ] = useState( '' );
	const [ run, setRun ] = useState( null );
	const [ runs, setRuns ] = useState( null );
	const [ busyId, setBusyId ] = useState( 0 );
	const [ historyError, setHistoryError ] = useState( '' );
	const [ rolling, setRolling ] = useState( false );
	const inspectToken = useRef( 0 );

	useEffect( () => {
		api.status().then( setStatus ).catch( ( e ) => setError( e.message || __( 'Could not load the migration screen.', 'nsol-custom-fields' ) ) );
	}, [] );

	// Read the chosen sources (debounced) so the lists on the next screen reflect them.
	const sourceKey = JSON.stringify( [ choices.sources, choices.jsonText ] );
	useEffect( () => {
		if ( step !== 'choose' || ! choices.sources.length || ( choices.sources.includes( 'json_text' ) && ! choices.jsonText.trim() && choices.sources.length === 1 ) ) {
			setInspected( null );
			return undefined;
		}
		const token = ++inspectToken.current;
		const timer = setTimeout( () => {
			setInspecting( true );
			setInspectError( '' );
			api.inspect( { sources: choices.sources, json_text: choices.jsonText || undefined } )
				.then( ( result ) => token === inspectToken.current && setInspected( result ) )
				.catch( ( e ) => token === inspectToken.current && setInspectError( e.message || __( 'Could not read the source.', 'nsol-custom-fields' ) ) )
				.finally( () => token === inspectToken.current && setInspecting( false ) );
		}, 350 );
		return () => clearTimeout( timer );
	}, [ step, sourceKey ] );

	useEffect( () => {
		if ( tab === 'history' ) {
			loadHistory();
		}
	}, [ tab ] );

	const loadHistory = () => api.runs().then( setRuns ).catch( ( e ) => setHistoryError( e.message ) );

	if ( error ) {
		return <p role="alert" className="notice notice-error inline">{ error }</p>;
	}
	if ( ! status ) {
		return <p role="status">{ __( 'Loading…', 'nsol-custom-fields' ) }</p>;
	}

	const request = buildRequest( choices );
	const goPreview = async () => {
		setBusy( true );
		setActionError( '' );
		try {
			setPreview( await api.preview( request ) );
			setStep( 'preview' );
		} catch ( e ) {
			setActionError( e.message || __( 'The preview could not be made.', 'nsol-custom-fields' ) );
		}
		setBusy( false );
	};
	const startRun = async ( mode, backup ) => {
		setBusy( true );
		setActionError( '' );
		try {
			setRun( await api.createRun( { ...request, mode, backup_confirmed: backup } ) );
			setStep( 'run' );
		} catch ( e ) {
			setActionError( e.message || __( 'The run could not be started.', 'nsol-custom-fields' ) );
		}
		setBusy( false );
	};
	const openRun = async ( id ) => {
		try {
			const full = await api.run( id );
			setRun( full );
			setTab( 'migrate' );
			setStep( full.status === 'complete' || full.status === 'rolled_back' ? 'report' : 'run' );
		} catch ( e ) {
			setHistoryError( e.message );
		}
	};
	const rollback = async ( id, from ) => {
		// eslint-disable-next-line no-alert
		if ( ! window.confirm( __( 'Roll this import back? Field groups and definitions it created are removed, ones it changed are restored, copied options and added references are removed. ACF\'s own data is not touched.', 'nsol-custom-fields' ) ) ) {
			return;
		}
		from === 'history' ? setBusyId( id ) : setRolling( true );
		try {
			const result = await api.rollback( id );
			if ( from === 'history' ) {
				await loadHistory();
				setHistoryError( result.rollback.failed ? sprintf( /* translators: %d: number of steps */ __( '%d step(s) could not be undone.', 'nsol-custom-fields' ), result.rollback.failed ) : '' );
			} else {
				setRun( await api.run( id ) );
			}
		} catch ( e ) {
			from === 'history' ? setHistoryError( e.message ) : setActionError( e.message );
		}
		setBusyId( 0 );
		setRolling( false );
	};
	const forget = async ( id ) => {
		// eslint-disable-next-line no-alert
		if ( ! window.confirm( __( 'Forget this run? Its report disappears, and so does the record that lets you roll it back.', 'nsol-custom-fields' ) ) ) {
			return;
		}
		setBusyId( id );
		try {
			await api.remove( id );
			await loadHistory();
			setHistoryError( '' );
		} catch ( e ) {
			setHistoryError( e.message );
		}
		setBusyId( 0 );
	};
	const resume = async ( id ) => {
		try {
			const current = await api.run( id );
			setRun( current );
			setTab( 'migrate' );
			setStep( 'run' );
		} catch ( e ) {
			setHistoryError( e.message );
		}
	};
	const fresh = () => {
		setChoices( initialChoices() );
		setPreview( null );
		setRun( null );
		setStep( 'overview' );
	};

	return (
		<div className="nsol-migration">
			<h1>{ __( 'Import / Migration', 'nsol-custom-fields' ) }</h1>
			<h2 className="nav-tab-wrapper" role="tablist">
				<button type="button" role="tab" aria-selected={ tab === 'migrate' } className={ `nav-tab ${ tab === 'migrate' ? 'nav-tab-active' : '' }` } onClick={ () => setTab( 'migrate' ) }>{ __( 'Migrate from ACF', 'nsol-custom-fields' ) }</button>
				<button type="button" role="tab" aria-selected={ tab === 'history' } className={ `nav-tab ${ tab === 'history' ? 'nav-tab-active' : '' }` } onClick={ () => setTab( 'history' ) }>{ __( 'History', 'nsol-custom-fields' ) }</button>
			</h2>

			{ tab === 'history' && (
				<HistoryView runs={ runs } busyId={ busyId } error={ historyError } onOpen={ openRun } onResume={ resume } onRollback={ ( id ) => rollback( id, 'history' ) } onRemove={ forget } />
			) }

			{ tab === 'migrate' && step === 'overview' && <OverviewStep status={ status } onStart={ () => setStep( 'choose' ) } /> }
			{ tab === 'migrate' && step === 'choose' && (
				<>
					<ChooseStep status={ status } choices={ choices } setChoices={ setChoices } inspected={ inspected } inspecting={ inspecting } inspectError={ inspectError } onBack={ () => setStep( 'overview' ) } onPreview={ goPreview } />
					{ actionError && <p role="alert" className="notice notice-error inline">{ actionError }</p> }
				</>
			) }
			{ tab === 'migrate' && step === 'preview' && preview && (
				<PreviewStep preview={ preview } busy={ busy } error={ actionError } onBack={ () => setStep( 'choose' ) } onDryRun={ () => startRun( 'dry', false ) } onStartLive={ ( backup ) => startRun( 'live', backup ) } />
			) }
			{ tab === 'migrate' && step === 'run' && run && (
				<RunStep key={ run.id } initial={ run } onFinished={ async ( finished ) => {
					try {
						setRun( await api.run( finished.id ) );
					} catch ( e ) {
						setRun( finished );
					}
					setStep( 'report' );
				} } />
			) }
			{ tab === 'migrate' && step === 'report' && run && (
				<>
					<ReportView run={ run } rolling={ rolling } onRollback={ () => rollback( run.id, 'report' ) } onNew={ fresh } />
					{ actionError && <p role="alert" className="notice notice-error inline">{ actionError }</p> }
				</>
			) }
		</div>
	);
}
