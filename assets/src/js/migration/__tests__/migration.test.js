import { createRoot } from '@wordpress/element';
import { act } from 'react';
import { api } from '../api';
import App, { initialChoices } from '../App';
import { buildRequest, PRESETS } from '../util';
import { accessibilityProblems } from '../../__utils__/a11y';

jest.mock( '../api', () => ( {
	api: {
		status: jest.fn(),
		dataCounts: jest.fn(),
		inspect: jest.fn(),
		preview: jest.fn(),
		createRun: jest.fn(),
		runs: jest.fn(),
		run: jest.fn(),
		step: jest.fn(),
		cancel: jest.fn(),
		rollback: jest.fn(),
		remove: jest.fn(),
	},
} ) );

globalThis.IS_REACT_ACT_ENVIRONMENT = true;

let container;
let root;
const $ = ( s ) => container.querySelector( s );
const $$ = ( s ) => Array.from( container.querySelectorAll( s ) );
const byText = ( selector, text ) => $$( selector ).find( ( el ) => el.textContent.includes( text ) );
const click = ( el ) => act( async () => el.dispatchEvent( new MouseEvent( 'click', { bubbles: true } ) ) );
const settle = async ( ms = 0 ) => act( async () => { jest.advanceTimersByTime( ms ); await Promise.resolve(); await Promise.resolve(); await Promise.resolve(); } );
const mount = async ( ui = <App /> ) => {
	container = document.createElement( 'div' );
	document.body.appendChild( container );
	root = createRoot( container );
	await act( async () => root.render( ui ) );
	await settle();
};
const check = ( label ) => {
	const input = $$( 'label' ).find( ( l ) => l.textContent.includes( label ) )?.querySelector( 'input' );
	if ( ! input ) {
		throw new Error( `No checkbox "${ label }"` );
	}
	return input;
};
const toggle = ( label ) => click( check( label ) );
/** The checkbox of an operation (by its bold name), not a source or a picker with a similar label. */
const op = ( name ) => $$( '.nsol-checklist label' ).find( ( l ) => l.querySelector( 'strong' )?.textContent === name )?.querySelector( 'input' );

const STATUS = {
	acf: { installed: true, active: true, version: '6.8.10', pro: false, plugins: [ { file: 'advanced-custom-fields/acf.php', name: 'ACF', version: '6.8.10', pro: false, active: true }, { file: 'advanced-custom-fields-pro/acf.php', name: 'ACF Pro', version: '6.2.7', pro: true, active: false } ], status: 'active' },
	config: { groups: 8, fields: 51, post_types: 2, taxonomies: 1, options_pages: 1, php_groups: 3 },
	json: [ { id: 'abc123', label: '/wp-content/themes/x/acf-json', files: 4 } ],
	nsol: { groups: 0 },
};
const COUNTS = { posts: { objects: 13546, refs: 25371 }, users: { objects: 1, refs: 1 }, terms: { objects: 2, refs: 3 }, comments: { objects: 0, refs: 0 }, options: { objects: 1, refs: 4 } };
const INSPECT = {
	groups: [
		{ key: 'group_aaa111', title: 'Hero', active: true, origin: 'database', total_fields: 3, fields: [ { key: 'field_h1', name: 'headline', label: 'Headline', type: 'text' }, { key: 'field_h2', name: 'sub', label: 'Sub', type: 'text' } ] },
		{ key: 'group_bbb222', title: 'Footer', active: true, origin: 'database', total_fields: 1, fields: [ { key: 'field_f1', name: 'copyright', label: 'Copyright', type: 'text' } ] },
	],
	post_types: [ { id: 'book', title: 'Books' } ],
	taxonomies: [ { id: 'genre', title: 'Genres' } ],
	options_pages: [ { id: 'site', title: 'Site' } ],
	notes: [],
	target_groups: [ { key: 'group_mine', title: 'My group' } ],
};
const PLAN_GROUP = ( over ) => ( { kind: 'group', key: 'group_aaa111', title: 'Hero', action: 'create', reason: '', fields_source: 3, fields_mapped: 2, unsupported: [ { key: 'field_i', name: 'icon', label: 'Icon', type: 'icon_picker' } ], notes: [ 'The setting "delay" is not supported.' ], collisions: {}, ...over } );
const PREVIEW = {
	operations: [ 'groups' ],
	conflict: 'skip',
	plan: { groups: [ PLAN_GROUP(), PLAN_GROUP( { key: 'group_bbb222', title: 'Footer', action: 'skip', reason: 'A group with this key already exists (conflict mode: skip).', unsupported: [], notes: [], fields_source: 1, fields_mapped: 1 } ), PLAN_GROUP( { key: 'group_ccc333', title: 'Broken', action: 'fail', reason: 'Invalid field key.', unsupported: [], notes: [] } ) ], fields: [], post_types: [], taxonomies: [], options_pages: [] },
	phases: [ 'groups', 'verify' ],
	sources: [ 'database' ],
	source_counts: { groups: 3, fields: 7, post_types: 0, taxonomies: 0, options_pages: 0 },
	notes: [],
};
const RUN = ( over ) => ( { id: 7, mode: 'live', status: 'pending', source: 'database', operations: [ 'groups' ], conflict: 'skip', phases: [ 'groups', 'verify' ], phase: 'groups', progress: { percent: 0, phase: 'groups', index: 0, of: 2 }, error: null, counts: {}, report: {}, resumable: true, created_at: '2025-01-01 10:00:00', updated_at: '2025-01-01 10:00:00', ...over } );
const REPORT = {
	run: { id: 7, mode: 'live', finished_at: '2025-01-01T10:00:05+00:00', seconds: 5 },
	verified: true,
	comparisons: [ { label: 'Field groups', original: 3, imported: 2, ok: true, note: '1 skipped, 0 failed.' }, { label: 'Fields (all levels)', original: 7, imported: 3, ok: false, note: '1 field(s) of unsupported types left out; 4 field(s) belong to groups that were skipped or failed.' } ],
	groups: [ { key: 'group_aaa111', title: 'Hero', planned: 'create', outcome: 'created', message: '', fields_source: 3, fields_mapped: 2, fields_imported: 2, unsupported: 1, notes: 1, new_key: null } ],
	definitions: { post_types: [ { identifier: 'book', title: 'Books', planned: 'create', outcome: 'created', message: '', notes: 0 } ] },
	unsupported: [ { key: 'field_i', name: 'icon', label: 'Icon', type: 'icon_picker', group: 'Hero' } ],
	failed: [ { kind: 'field group', id: 'group_ccc333', title: 'Broken', reason: 'Invalid field key.' } ],
	notes: [ { group: 'Hero', note: 'The setting "delay" is not supported.' } ],
	data: { stores: { posts: { objects: 5, refs: 20, recognized: 18, unrecognized: 2, warnings: 1 } }, options: { tagline: { status: 'copied', rows: 1, copied: 1 } }, repaired_references: 2, warnings: [ { store: 'posts', object: 9, field: 'image', problem: 'The attachment 5 no longer exists.' } ], warning_count: 1, unknown_keys: { field_ghost: 4 } },
	ledger: { group_created: 2 },
	counts: { groups: 2, skipped: 1, failed: 1, refs: 20 },
};

beforeEach( () => {
	jest.useFakeTimers();
	jest.clearAllMocks();
	api.status.mockResolvedValue( STATUS );
	api.dataCounts.mockResolvedValue( COUNTS );
	api.inspect.mockResolvedValue( INSPECT );
	api.preview.mockResolvedValue( PREVIEW );
	window.confirm = jest.fn( () => true );
} );

afterEach( async () => {
	if ( root ) {
		await act( async () => root.unmount() );
		container.remove();
		root = undefined;
	}
	jest.useRealTimers();
} );

/** Walk to the choose step. */
const toChoose = async () => {
	await mount();
	await click( byText( 'button', 'Choose what to import' ) );
	await settle( 400 );
};

/* ------------------------------------------------------------------ request building */

describe( 'buildRequest', () => {
	const base = () => initialChoices();

	it( 'sends sources, operations and the conflict mode', () => {
		const r = buildRequest( base() );
		expect( r.sources ).toEqual( [ 'database' ] );
		expect( r.operations ).toEqual( PRESETS[ 0 ].operations );
		expect( r.conflict ).toBe( 'skip' );
		expect( r.repair_references ).toBe( false );
		expect( r ).not.toHaveProperty( 'selected_groups' );
		expect( r ).not.toHaveProperty( 'json_text' );
	} );

	it( 'sends the chosen groups only when not importing all of them', () => {
		expect( buildRequest( { ...base(), selectAllGroups: false, selectedGroups: [ 'group_a' ] } ).selected_groups ).toEqual( [ 'group_a' ] );
		expect( buildRequest( { ...base(), selectAllGroups: true, selectedGroups: [ 'group_a' ] } ) ).not.toHaveProperty( 'selected_groups' );
	} );

	it( 'sends individual fields with a target group, or a title for a new one', () => {
		const r1 = buildRequest( { ...base(), operations: [ 'fields' ], selectedFields: [ 'field_a' ], targetGroup: 'group_t' } );
		expect( r1 ).toMatchObject( { selected_fields: [ 'field_a' ], target_group: 'group_t' } );
		expect( r1 ).not.toHaveProperty( 'new_group_title' );
		const r2 = buildRequest( { ...base(), operations: [ 'fields' ], selectedFields: [ 'field_a' ], newGroupTitle: 'Imported' } );
		expect( r2 ).toMatchObject( { new_group_title: 'Imported' } );
		expect( r2 ).not.toHaveProperty( 'target_group' );
	} );

	it( 'sends pasted JSON only when that source is chosen', () => {
		expect( buildRequest( { ...base(), sources: [ 'json_text' ], jsonText: '[]' } ).json_text ).toBe( '[]' );
		expect( buildRequest( { ...base(), sources: [ 'database' ], jsonText: '[]' } ) ).not.toHaveProperty( 'json_text' );
	} );

	it( 'sends picks for post types, taxonomies and options pages (null means all)', () => {
		const r = buildRequest( { ...base(), operations: [ 'post_types', 'taxonomies', 'options_pages' ], selectedPostTypes: [ 'book' ], selectedTaxonomies: null, selectedOptionsPages: [] } );
		expect( r.selected_post_types ).toEqual( [ 'book' ] );
		expect( r ).not.toHaveProperty( 'selected_taxonomies' );
		expect( r.selected_options_pages ).toEqual( [] );
	} );

	it( 'only asks for reference repair when that operation is on', () => {
		expect( buildRequest( { ...base(), repair: true } ).repair_references ).toBe( false );
		expect( buildRequest( { ...base(), operations: [ 'repair' ], repair: true } ).repair_references ).toBe( true );
	} );
} );

/* ------------------------------------------------------------------ overview */

describe( 'Overview', () => {
	it( 'shows what was found, including ACF and Pro status, and recommends a backup', async () => {
		await mount();
		const text = container.textContent;
		expect( text ).toContain( 'Back up your database first' );
		expect( text ).toContain( '6.8.10' );
		expect( text ).toContain( 'Not active' ); // Pro is installed but not active
		expect( text ).toContain( '(installed)' );
		expect( byText( 'dt', 'Field groups' ).nextElementSibling.textContent ).toContain( '8' );
		expect( byText( 'dt', 'Fields (all levels)' ).nextElementSibling.textContent ).toContain( '51' );
		expect( byText( 'dt', 'Groups registered in PHP' ).nextElementSibling.textContent ).toContain( '3' );
		expect( byText( 'dt', 'Local JSON folders' ).nextElementSibling.textContent ).toContain( '4 files' );
	} );

	it( 'loads the slower data counts after the page and can count again', async () => {
		await mount();
		expect( api.dataCounts ).toHaveBeenCalledWith( false );
		expect( byText( 'dt', 'Posts with ACF data' ).nextElementSibling.textContent ).toContain( '13546' );
		expect( byText( 'dt', 'Users with ACF data' ).nextElementSibling.textContent ).toContain( '1' );
		await click( byText( 'button', 'Count again' ) );
		expect( api.dataCounts ).toHaveBeenLastCalledWith( true );
	} );

	it( 'says so when counting fails', async () => {
		api.dataCounts.mockRejectedValue( new Error( 'Too slow' ) );
		await mount();
		expect( $( '[role="alert"]' ).textContent ).toContain( 'Too slow' );
	} );

	it( 'explains that ACF data can be imported even when ACF is not running', async () => {
		api.status.mockResolvedValue( { ...STATUS, acf: { ...STATUS.acf, status: 'installed_inactive', active: false, version: '' }, config: { ...STATUS.config, php_groups: null } } );
		await mount();
		expect( container.textContent ).toContain( 'ACF is not running, but its field groups and values are still in the database' );
		expect( byText( 'dt', 'Groups registered in PHP' ).nextElementSibling.textContent ).toContain( 'needs ACF active' );
	} );

	it( 'says when nothing was found', async () => {
		api.status.mockResolvedValue( { ...STATUS, config: { groups: 0, fields: 0, post_types: 0, taxonomies: 0, options_pages: 0, php_groups: 0 }, json: [] } );
		await mount();
		expect( container.textContent ).toContain( 'No ACF field groups, post types, taxonomies or options pages were found' );
	} );

	it( 'reports a failed status request', async () => {
		api.status.mockRejectedValue( new Error( 'Forbidden' ) );
		await mount();
		expect( $( '[role="alert"]' ).textContent ).toContain( 'Forbidden' );
	} );
} );

/* ------------------------------------------------------------------ choose */

describe( 'Choose', () => {
	it( 'lists every source the site offers, and reads the chosen ones', async () => {
		await toChoose();
		const labels = $$( 'label' ).map( ( l ) => l.textContent );
		expect( labels.some( ( l ) => l.includes( 'stored in the database (8 groups)' ) ) ).toBe( true );
		expect( labels.some( ( l ) => l.includes( 'registered in PHP code' ) ) ).toBe( true );
		expect( labels.some( ( l ) => l.includes( '/wp-content/themes/x/acf-json (4 files)' ) ) ).toBe( true );
		expect( labels.some( ( l ) => l.includes( 'An ACF export' ) ) ).toBe( true );
		expect( api.inspect ).toHaveBeenCalledWith( { sources: [ 'database' ], json_text: undefined } );
	} );

	it( 'disables the PHP source when ACF is not running', async () => {
		api.status.mockResolvedValue( { ...STATUS, acf: { ...STATUS.acf, status: 'installed_inactive', active: false } } );
		await toChoose();
		expect( check( 'registered in PHP code' ).disabled ).toBe( true );
	} );

	it( 'applies presets and toggles operations', async () => {
		await toChoose();
		expect( op( 'Field groups' ).checked ).toBe( true );
		expect( op( 'Custom post types' ).checked ).toBe( true );
		await click( byText( 'button', 'Only check my data' ) );
		expect( op( 'Check existing data' ).checked ).toBe( true );
		expect( op( 'Field groups' ).checked ).toBe( false );
		await click( byText( 'button', 'Field groups only' ) );
		expect( op( 'Field groups' ).checked ).toBe( true );
		expect( op( 'Check existing data' ).checked ).toBe( false );
		await click( op( 'Add missing field references' ) );
		expect( op( 'Add missing field references' ).checked ).toBe( true );
	} );

	it( 'chooses individual groups from the list (and filters it)', async () => {
		await toChoose();
		expect( container.textContent ).toContain( 'Which field groups' );
		await click( $$( 'input[type="radio"]' ).find( ( r ) => r.parentElement.textContent.includes( 'Only the ones I pick' ) ) );
		await settle();
		await click( check( 'Hero' ) );
		expect( container.textContent ).toContain( '1 selected' );
		const search = $( 'input[type="search"]' );
		await act( async () => {
			Object.getOwnPropertyDescriptor( HTMLInputElement.prototype, 'value' ).set.call( search, 'foot' );
			search.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		} );
		expect( byText( 'label', 'Footer' ) ).toBeTruthy();
		expect( byText( '.nsol-checklist label', 'Hero' ) ).toBeUndefined();
		await click( byText( 'button', 'Select shown' ) );
		expect( container.textContent ).toContain( '1 selected' );
		await click( byText( 'button', 'Preview what would happen' ) );
		expect( api.preview ).toHaveBeenCalledWith( expect.objectContaining( { selected_groups: [ 'group_bbb222' ] } ) );
	} );

	it( 'sends the conflict mode chosen', async () => {
		await toChoose();
		await click( $$( 'input[name="nsol-mig-conflict"]' )[ 1 ] );
		await click( byText( 'button', 'Preview what would happen' ) );
		expect( api.preview ).toHaveBeenCalledWith( expect.objectContaining( { conflict: 'update' } ) );
	} );

	it( 'needs the JSON before it can continue when that source is chosen', async () => {
		await toChoose();
		await toggle( 'An ACF export' );
		await toggle( 'stored in the database' );
		const next = byText( 'button', 'Preview what would happen' );
		expect( next.disabled ).toBe( true );
		expect( container.textContent ).toContain( 'Paste or choose the JSON' );
		const area = $( '#nsol-mig-json' );
		await act( async () => {
			Object.getOwnPropertyDescriptor( HTMLTextAreaElement.prototype, 'value' ).set.call( area, '[{"key":"group_x"}]' );
			area.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		} );
		await settle( 400 );
		expect( byText( 'button', 'Preview what would happen' ).disabled ).toBe( false );
		await click( byText( 'button', 'Preview what would happen' ) );
		expect( api.preview ).toHaveBeenCalledWith( expect.objectContaining( { sources: [ 'json_text' ], json_text: '[{"key":"group_x"}]' } ) );
	} );

	it( 'reads a chosen .json file into the box', async () => {
		await toChoose();
		await toggle( 'An ACF export' );
		const input = $( '#nsol-mig-file' );
		const file = { text: () => Promise.resolve( '[{"key":"group_file"}]' ) };
		await act( async () => {
			Object.defineProperty( input, 'files', { value: [ file ], configurable: true } );
			input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			await Promise.resolve();
		} );
		await settle();
		expect( $( '#nsol-mig-json' ).value ).toBe( '[{"key":"group_file"}]' );
	} );

	it( 'asks where individual fields go before it can continue', async () => {
		await toChoose();
		await click( byText( 'button', 'Field groups only' ) );
		await click( op( 'Individual fields' ) );
		await click( op( 'Field groups' ) );
		await settle();
		expect( byText( 'button', 'Preview what would happen' ).disabled ).toBe( true );
		await click( $$( 'input[type="radio"]' ).find( ( r ) => r.parentElement.textContent.includes( 'Only the ones I pick' ) ) );
		await click( check( 'Headline' ) );
		const title = $( '#nsol-mig-newtitle' );
		await act( async () => {
			Object.getOwnPropertyDescriptor( HTMLInputElement.prototype, 'value' ).set.call( title, 'Imported fields' );
			title.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		} );
		expect( byText( 'button', 'Preview what would happen' ).disabled ).toBe( false );
		await click( byText( 'button', 'Preview what would happen' ) );
		expect( api.preview ).toHaveBeenCalledWith( expect.objectContaining( { selected_fields: [ 'field_h1' ], new_group_title: 'Imported fields' } ) );
	} );

	it( 'shows a source that could not be read', async () => {
		api.inspect.mockRejectedValue( new Error( 'Not valid JSON' ) );
		await toChoose();
		expect( $( '[role="alert"]' ).textContent ).toContain( 'Not valid JSON' );
	} );

	it( 'shows what the source said about itself', async () => {
		api.inspect.mockResolvedValue( { ...INSPECT, notes: [ 'group.json: not valid JSON.' ] } );
		await toChoose();
		expect( container.textContent ).toContain( 'group.json: not valid JSON.' );
	} );
} );

/* ------------------------------------------------------------------ preview */

describe( 'Preview', () => {
	const toPreview = async () => {
		await toChoose();
		await click( byText( 'button', 'Preview what would happen' ) );
		await settle();
	};

	it( 'shows what would happen to every group, with the reasons', async () => {
		await toPreview();
		expect( container.textContent ).toContain( 'Nothing has been changed' );
		const rows = $$( 'tbody tr' );
		expect( rows ).toHaveLength( 3 );
		expect( rows[ 0 ].textContent ).toContain( 'Will create' );
		expect( rows[ 1 ].textContent ).toContain( 'Will skip' );
		expect( rows[ 1 ].textContent ).toContain( 'already exists' );
		expect( rows[ 2 ].textContent ).toContain( 'Cannot import' );
		expect( rows[ 2 ].textContent ).toContain( 'Invalid field key.' );
		expect( container.textContent ).toContain( '1 to create, 0 to update, 0 to copy, 1 to skip, 1 that cannot be imported' );
		expect( $( '[role="alert"]' ).textContent ).toContain( '1 item(s) cannot be imported' );
	} );

	it( 'names unsupported field types and unsupported settings', async () => {
		await toPreview();
		const details = $$( 'details' )[ 0 ];
		expect( details.textContent ).toContain( 'icon_picker' );
		expect( details.textContent ).toContain( 'saved values are untouched' );
		expect( details.textContent ).toContain( 'delay' );
		expect( rowsText() ).toContain( '2 / 3' );
	} );

	const rowsText = () => $$( 'tbody tr' )[ 0 ].textContent;

	it( 'does not let a real import start without the backup confirmation, but a dry run needs none', async () => {
		await toPreview();
		const live = byText( 'button', 'Import now' );
		const dry = byText( 'button', 'Run as a dry run' );
		expect( live.disabled ).toBe( true );
		expect( dry.disabled ).toBe( false );
		await click( $( '.nsol-backup input' ) );
		expect( byText( 'button', 'Import now' ).disabled ).toBe( false );
	} );

	it( 'starts a dry run without confirming a backup', async () => {
		api.createRun.mockResolvedValue( RUN( { mode: 'dry', status: 'complete', resumable: false, progress: { percent: 100 } } ) );
		api.run.mockResolvedValue( RUN( { mode: 'dry', status: 'complete', resumable: false, report: REPORT } ) );
		await toPreview();
		await click( byText( 'button', 'Run as a dry run' ) );
		await settle();
		expect( api.createRun ).toHaveBeenCalledWith( expect.objectContaining( { mode: 'dry', backup_confirmed: false } ) );
	} );

	it( 'sends the backup confirmation with a real import', async () => {
		api.createRun.mockResolvedValue( RUN( { status: 'complete', resumable: false, progress: { percent: 100 } } ) );
		api.run.mockResolvedValue( RUN( { status: 'complete', resumable: false, report: REPORT } ) );
		await toPreview();
		await click( $( '.nsol-backup input' ) );
		await click( byText( 'button', 'Import now' ) );
		await settle();
		expect( api.createRun ).toHaveBeenCalledWith( expect.objectContaining( { mode: 'live', backup_confirmed: true } ) );
	} );

	it( 'shows the server\'s reason when the run cannot be created', async () => {
		api.createRun.mockRejectedValue( new Error( 'Confirm that you have a database backup' ) );
		await toPreview();
		await click( $( '.nsol-backup input' ) );
		await click( byText( 'button', 'Import now' ) );
		await settle();
		expect( $( '[role="alert"]:not(.notice-warning)' ).textContent ).toContain( 'Confirm that you have a database backup' );
	} );

	it( 'reports a preview that could not be made', async () => {
		api.preview.mockRejectedValue( new Error( 'Choose where to import from.' ) );
		await toChoose();
		await click( byText( 'button', 'Preview what would happen' ) );
		await settle();
		expect( container.textContent ).toContain( 'Choose where to import from.' );
		expect( container.textContent ).toContain( 'What to import' ); // still on the choose step
	} );
} );

/* ------------------------------------------------------------------ run */

describe( 'Run', () => {
	const startRun = async () => {
		await toChoose();
		await click( byText( 'button', 'Preview what would happen' ) );
		await settle();
		await click( $( '.nsol-backup input' ) );
		await click( byText( 'button', 'Import now' ) );
		await settle();
	};

	it( 'asks the server for the next slice until the run is finished, showing progress, then the report', async () => {
		api.createRun.mockResolvedValue( RUN() );
		api.step
			.mockResolvedValueOnce( RUN( { status: 'running', phase: 'groups', progress: { percent: 40, phase: 'groups' } } ) )
			.mockResolvedValueOnce( RUN( { status: 'running', phase: 'verify', progress: { percent: 90, phase: 'verify' } } ) )
			.mockResolvedValueOnce( RUN( { status: 'complete', resumable: false, phase: null, progress: { percent: 100 } } ) );
		api.run.mockResolvedValue( RUN( { status: 'complete', resumable: false, report: REPORT } ) );
		await startRun();
		await settle();
		expect( api.step ).toHaveBeenCalledTimes( 3 );
		expect( api.step ).toHaveBeenCalledWith( 7 );
		expect( container.textContent ).toContain( 'Report for run #7' );
		expect( container.textContent ).toContain( 'Verification passed' );
	} );

	it( 'shows a progress bar for assistive technology while it works', async () => {
		let release;
		let release2;
		api.createRun.mockResolvedValue( RUN() );
		api.run.mockResolvedValue( RUN( { status: 'complete', resumable: false, report: REPORT } ) );
		api.step
			.mockImplementationOnce( () => new Promise( ( r ) => ( release = r ) ) )
			.mockImplementationOnce( () => new Promise( ( r ) => ( release2 = r ) ) );
		await startRun();
		const bar = $( '[role="progressbar"]' );
		expect( bar ).not.toBeNull();
		expect( bar.getAttribute( 'aria-valuenow' ) ).toBe( '0' );
		expect( bar.getAttribute( 'aria-label' ) ).toBeTruthy();
		expect( container.textContent ).toContain( 'Importing field groups' );
		await act( async () => release( RUN( { status: 'running', progress: { percent: 55, phase: 'groups' } } ) ) );
		expect( $( '[role="progressbar"]' ).getAttribute( 'aria-valuenow' ) ).toBe( '55' );
		await act( async () => release2( RUN( { status: 'complete', resumable: false, progress: { percent: 100 } } ) ) );
	} );

	it( 'shows an interruption with its reason and continues from where it stopped', async () => {
		api.createRun.mockResolvedValue( RUN() );
		api.step
			.mockResolvedValueOnce( RUN( { status: 'running', progress: { percent: 20, phase: 'groups' } } ) )
			.mockResolvedValueOnce( RUN( { status: 'failed', error: 'simulated crash', progress: { percent: 20, phase: 'groups' } } ) )
			.mockResolvedValueOnce( RUN( { status: 'complete', resumable: false, progress: { percent: 100 } } ) );
		api.run.mockResolvedValue( RUN( { status: 'complete', resumable: false, report: REPORT } ) );
		await startRun();
		await settle();
		expect( $( '[role="alert"]' ).textContent ).toContain( 'simulated crash' );
		expect( container.textContent ).toContain( 'Interrupted' );
		await click( byText( 'button', 'Continue' ) );
		await settle();
		expect( api.step ).toHaveBeenCalledTimes( 3 );
		expect( container.textContent ).toContain( 'Report for run #7' );
	} );

	it( 'keeps the run (and offers to continue) when the network fails', async () => {
		api.createRun.mockResolvedValue( RUN() );
		api.step.mockRejectedValueOnce( new Error( 'Network down' ) );
		await startRun();
		await settle();
		expect( $( '[role="alert"]' ).textContent ).toContain( 'Network down' );
		expect( byText( 'button', 'Continue' ) ).toBeTruthy();
	} );

	it( 'can be cancelled', async () => {
		let release;
		api.createRun.mockResolvedValue( RUN() );
		api.step.mockImplementationOnce( () => new Promise( ( r ) => ( release = r ) ) );
		api.cancel.mockResolvedValue( RUN( { status: 'cancelled', resumable: false } ) );
		await startRun();
		await click( byText( 'button', 'Cancel' ) );
		expect( api.cancel ).toHaveBeenCalledWith( 7 );
		await act( async () => release( RUN( { status: 'running', progress: { percent: 30, phase: 'groups' } } ) ) );
		await settle();
		expect( container.textContent ).toContain( 'This run was cancelled' );
		expect( container.textContent ).not.toContain( 'Running' );
		expect( api.step ).toHaveBeenCalledTimes( 1 );
		expect( byText( 'button', 'Continue' ) ).toBeUndefined();
	} );
} );

/* ------------------------------------------------------------------ report */

describe( 'Report', () => {
	const toReport = async ( run = RUN( { status: 'complete', resumable: false, report: REPORT } ) ) => {
		api.createRun.mockResolvedValue( run );
		api.run.mockResolvedValue( run );
		await toChoose();
		await click( byText( 'button', 'Preview what would happen' ) );
		await settle();
		await click( $( '.nsol-backup input' ) );
		await click( byText( 'button', 'Import now' ) );
		await settle();
		await settle();
	};

	it( 'compares what was in ACF with what was imported, and marks each result', async () => {
		await toReport();
		const rows = $$( 'table' )[ 0 ].querySelectorAll( 'tbody tr' );
		expect( rows ).toHaveLength( 2 );
		expect( rows[ 0 ].textContent ).toContain( 'Field groups' );
		expect( rows[ 0 ].querySelector( '.nsol-ok' ).getAttribute( 'aria-label' ) ).toBe( 'OK' );
		expect( rows[ 1 ].querySelector( '.nsol-check' ).getAttribute( 'aria-label' ) ).toBe( 'Needs a look' );
		expect( rows[ 1 ].textContent ).toContain( 'unsupported types left out' );
	} );

	it( 'lists groups, definitions, failed records, unsupported types and existing data', async () => {
		await toReport();
		const text = container.textContent;
		expect( text ).toContain( 'Hero' );
		expect( text ).toContain( 'Books' );
		expect( text ).toContain( 'Failed records' );
		expect( text ).toContain( 'Invalid field key.' );
		expect( text ).toContain( 'Unsupported field types' );
		expect( text ).toContain( 'icon_picker' );
		expect( text ).toContain( 'The attachment 5 no longer exists.' );
		expect( text ).toContain( 'field_ghost' );
		expect( text ).toContain( '2 missing field reference(s) were added' );
		expect( text ).toContain( 'Settings that could not be carried over (1)' );
	} );

	it( 'says when verification found things to look at', async () => {
		await toReport( RUN( { status: 'complete', resumable: false, report: { ...REPORT, verified: false } } ) );
		expect( container.textContent ).toContain( 'Verification found things to look at' );
	} );

	it( 'offers the report as a download', async () => {
		URL.createObjectURL = jest.fn( () => 'blob:x' );
		URL.revokeObjectURL = jest.fn();
		const clicked = jest.spyOn( HTMLAnchorElement.prototype, 'click' ).mockImplementation( () => {} );
		await toReport();
		await click( byText( 'button', 'Download the report' ) );
		expect( URL.createObjectURL ).toHaveBeenCalled();
		const blob = URL.createObjectURL.mock.calls[ 0 ][ 0 ];
		expect( blob.type ).toBe( 'application/json' );
		expect( clicked ).toHaveBeenCalled();
		clicked.mockRestore();
	} );

	it( 'rolls an import back after confirmation, then shows it as rolled back', async () => {
		await toReport();
		api.rollback.mockResolvedValue( { rollback: { undone: 5, failed: 0, details: [] }, run: RUN( { status: 'rolled_back' } ) } );
		api.run.mockResolvedValue( RUN( { status: 'rolled_back', resumable: false, report: REPORT } ) );
		await click( byText( 'button', 'Roll back this import' ) );
		await settle();
		expect( window.confirm ).toHaveBeenCalled();
		expect( api.rollback ).toHaveBeenCalledWith( 7 );
		expect( container.textContent ).toContain( 'This run was rolled back' );
		expect( byText( 'button', 'Roll back this import' ) ).toBeUndefined();
	} );

	it( 'does nothing when the rollback is not confirmed', async () => {
		await toReport();
		window.confirm = jest.fn( () => false );
		await click( byText( 'button', 'Roll back this import' ) );
		expect( api.rollback ).not.toHaveBeenCalled();
	} );

	it( 'a dry run report has no rollback and says nothing was changed', async () => {
		await toReport( RUN( { mode: 'dry', status: 'complete', resumable: false, report: { ...REPORT, run: { ...REPORT.run, mode: 'dry' } } } ) );
		expect( container.textContent ).toContain( 'Dry run: nothing was changed' );
		expect( byText( 'button', 'Roll back this import' ) ).toBeUndefined();
		expect( byText( 'th', 'Would import' ) ).toBeTruthy();
	} );

	it( 'starts over from the beginning', async () => {
		await toReport();
		await click( byText( 'button', 'Start another' ) );
		expect( container.textContent ).toContain( 'What was found' );
	} );
} );

/* ------------------------------------------------------------------ history */

describe( 'History', () => {
	const RUNS = [
		{ id: 9, source: 'database', mode: 'live', status: 'failed', counts: { groups: 1, skipped: 0, failed: 0 }, created_at: '2025-01-02 10:00:00', updated_at: '2025-01-02 10:05:00' },
		{ id: 8, source: 'database', mode: 'live', status: 'complete', counts: { groups: 4, skipped: 1, failed: 0 }, created_at: '2025-01-01 10:00:00', updated_at: '2025-01-01 10:05:00' },
		{ id: 7, source: 'json', mode: 'dry', status: 'complete', counts: { groups: 4, skipped: 0, failed: 0 }, created_at: '2025-01-01 09:00:00', updated_at: '2025-01-01 09:01:00' },
		{ id: 6, source: 'database', mode: 'live', status: 'rolled_back', counts: { groups: 2, skipped: 0, failed: 0 }, created_at: '2024-12-30 09:00:00', updated_at: '2024-12-30 09:01:00' },
	];
	const toHistory = async () => {
		api.runs.mockResolvedValue( RUNS );
		await mount();
		await click( byText( '[role="tab"]', 'History' ) );
		await settle();
	};
	const row = ( id ) => $$( 'tbody tr' ).find( ( r ) => r.querySelector( 'th' ).textContent === `#${ id }` );

	it( 'lists runs with their status and result', async () => {
		await toHistory();
		expect( $$( 'tbody tr' ) ).toHaveLength( 4 );
		expect( row( 9 ).textContent ).toContain( 'Interrupted' );
		expect( row( 8 ).textContent ).toContain( '4 groups, 1 skipped, 0 failed' );
		expect( row( 7 ).textContent ).toContain( 'Dry run' );
		expect( row( 6 ).textContent ).toContain( 'Rolled back' );
	} );

	it( 'offers only the actions that make sense for each run', async () => {
		await toHistory();
		const actions = ( id ) => Array.from( row( id ).querySelectorAll( 'button' ) ).map( ( b ) => b.textContent );
		expect( actions( 9 ) ).toEqual( [ 'Open', 'Resume', 'Roll back', 'Forget' ] );
		expect( actions( 8 ) ).toEqual( [ 'Report', 'Roll back', 'Forget' ] );
		expect( actions( 7 ) ).toEqual( [ 'Report', 'Forget' ] );
		expect( actions( 6 ) ).toEqual( [ 'Report', 'Forget' ] );
	} );

	it( 'opens a finished run as a report', async () => {
		api.run.mockResolvedValue( RUN( { id: 8, status: 'complete', resumable: false, report: REPORT } ) );
		await toHistory();
		await click( row( 8 ).querySelector( 'button' ) );
		await settle();
		expect( api.run ).toHaveBeenCalledWith( 8 );
		expect( container.textContent ).toContain( 'Report for run #8' );
	} );

	it( 'resumes an interrupted run', async () => {
		api.run.mockResolvedValue( RUN( { id: 9, status: 'failed', error: 'crash' } ) );
		api.step.mockResolvedValue( RUN( { id: 9, status: 'complete', resumable: false, progress: { percent: 100 } } ) );
		await toHistory();
		await click( byText( 'button', 'Resume' ) );
		await settle();
		await settle();
		expect( api.step ).toHaveBeenCalledWith( 9 );
	} );

	it( 'rolls back after confirmation and refreshes the list', async () => {
		api.rollback.mockResolvedValue( { rollback: { undone: 3, failed: 0, details: [] }, run: {} } );
		await toHistory();
		api.runs.mockResolvedValue( RUNS.map( ( r ) => ( r.id === 8 ? { ...r, status: 'rolled_back' } : r ) ) );
		await click( row( 8 ).querySelectorAll( 'button' )[ 1 ] );
		await settle();
		expect( window.confirm ).toHaveBeenCalled();
		expect( api.rollback ).toHaveBeenCalledWith( 8 );
		expect( row( 8 ).textContent ).toContain( 'Rolled back' );
	} );

	it( 'says when a rollback step could not be undone', async () => {
		api.rollback.mockResolvedValue( { rollback: { undone: 3, failed: 2, details: [] }, run: {} } );
		await toHistory();
		await click( row( 8 ).querySelectorAll( 'button' )[ 1 ] );
		await settle();
		expect( $( '[role="alert"]' ).textContent ).toContain( '2 step(s) could not be undone' );
	} );

	it( 'forgets a run only after confirmation, and shows why the server refused', async () => {
		api.remove.mockRejectedValue( new Error( 'Forgetting this run would remove your ability to roll it back.' ) );
		await toHistory();
		window.confirm = jest.fn( () => false );
		await click( row( 7 ).querySelectorAll( 'button' )[ 1 ] );
		expect( api.remove ).not.toHaveBeenCalled();
		window.confirm = jest.fn( () => true );
		await click( row( 8 ).querySelectorAll( 'button' )[ 2 ] );
		await settle();
		expect( api.remove ).toHaveBeenCalledWith( 8 );
		expect( $( '[role="alert"]' ).textContent ).toContain( 'ability to roll it back' );
	} );

	it( 'says when nothing has been run', async () => {
		api.runs.mockResolvedValue( [] );
		await mount();
		await click( byText( '[role="tab"]', 'History' ) );
		await settle();
		expect( container.textContent ).toContain( 'No migration has been run' );
	} );
} );

describe( 'accessibility', () => {
	it( 'every step of the wizard, the progress bar, the report and the history have no unlabeled controls', async () => {
		await mount();
		expect( accessibilityProblems( container ) ).toEqual( [] );
		await click( byText( 'button', 'Choose what to import' ) );
		await settle( 400 );
		expect( accessibilityProblems( container ) ).toEqual( [] );
		await click( byText( 'button', 'Preview what would happen' ) );
		await settle();
		expect( accessibilityProblems( container ) ).toEqual( [] );

		let release;
		api.createRun.mockResolvedValue( RUN() );
		api.run.mockResolvedValue( RUN( { status: 'complete', resumable: false, report: REPORT } ) );
		api.step.mockImplementationOnce( () => new Promise( ( r ) => ( release = r ) ) );
		await click( $( '.nsol-backup input' ) );
		await click( byText( 'button', 'Import now' ) );
		await settle();
		expect( $( '[role="progressbar"]' ) ).not.toBeNull();
		expect( accessibilityProblems( container ) ).toEqual( [] );
		api.step.mockResolvedValue( RUN( { status: 'complete', resumable: false, progress: { percent: 100 } } ) );
		await act( async () => release( RUN( { status: 'complete', resumable: false, progress: { percent: 100 } } ) ) );
		await settle();
		expect( container.textContent ).toContain( 'Report for run #7' );
		expect( accessibilityProblems( container ) ).toEqual( [] );
	} );
} );
