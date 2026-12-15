/**
 * Mounts the real builder against a mocked REST API and drives it like a user.
 */
import { createRoot } from '@wordpress/element';
import { act } from 'react';
import App from '../App';
import { api } from '../api';
import { accessibilityProblems } from '../../__utils__/a11y';

jest.mock( '../api', () => ( {
	api: {
		config: jest.fn(),
		choices: jest.fn(),
		list: jest.fn(),
		get: jest.fn(),
		create: jest.fn(),
		update: jest.fn(),
		remove: jest.fn(),
		duplicate: jest.fn(),
		setActive: jest.fn(),
		reorder: jest.fn(),
	},
} ) );

globalThis.IS_REACT_ACT_ENVIRONMENT = true;

const CONFIG = {
	fieldTypes: [
		{ type: 'text', label: 'Text', category: 'basic', icon: 'dashicons-editor-textcolor', defaults: { default_value: '', placeholder: '', maxlength: '' }, schema: [ { name: 'maxlength', label: 'Character limit', kind: 'number', default: '' } ] },
		{ type: 'number', label: 'Number', category: 'basic', icon: 'dashicons-calculator', defaults: { default_value: '', placeholder: '', min: '', max: '' }, schema: [ { name: 'min', label: 'Minimum value', kind: 'number', default: '' } ] },
		{ type: 'message', label: 'Message', category: 'layout', icon: 'dashicons-info', defaults: { message: '' }, supports: { required: false, instructions: true, stores: false }, schema: [ { name: 'message', label: 'Message text', kind: 'textarea', default: '' } ] },
		{ type: 'select', label: 'Select', category: 'basic', icon: 'dashicons-arrow-down-alt2', defaults: { default_value: '', choices: '', post_type: [] }, supports: { required: true, instructions: true, stores: true }, schema: [ { name: 'choices', label: 'Choices', kind: 'textarea', default: '' }, { name: 'post_type', label: 'Filter by post type', kind: 'multiselect', default: [], choices: { post: 'Post', page: 'Page' } } ] },
	],
	locationParams: [ { param: 'post_type', label: 'Post Type', group: 'Post' }, { param: 'page_template', label: 'Page Template', group: 'Post' } ],
	operators: [ { value: '==', label: 'is equal to' }, { value: '!=', label: 'is not equal to' } ],
};

let container;
let root;

const flush = () => act( async () => { await new Promise( ( r ) => setTimeout( r, 0 ) ); } );
const $ = ( sel ) => container.querySelector( sel );
const $$ = ( sel ) => Array.from( container.querySelectorAll( sel ) );
const byText = ( sel, text ) => $$( sel ).find( ( el ) => el.textContent.trim().includes( text ) );

const click = async ( el ) => {
	if ( ! el ) {
		throw new Error( 'click target not found' );
	}
	await act( async () => { el.dispatchEvent( new MouseEvent( 'click', { bubbles: true } ) ); } );
};
const type = async ( el, value ) => {
	const proto = el instanceof window.HTMLTextAreaElement ? window.HTMLTextAreaElement.prototype : el instanceof window.HTMLSelectElement ? window.HTMLSelectElement.prototype : window.HTMLInputElement.prototype;
	await act( async () => {
		Object.getOwnPropertyDescriptor( proto, 'value' ).set.call( el, value );
		el.dispatchEvent( new Event( el instanceof window.HTMLSelectElement ? 'change' : 'input', { bubbles: true } ) );
	} );
};

const mount = async ( url = '/wp-admin/admin.php?page=nsol-custom-fields-groups' ) => {
	window.history.replaceState( {}, '', url );
	container = document.createElement( 'div' );
	document.body.appendChild( container );
	root = createRoot( container );
	await act( async () => { root.render( <App pageUrl="/wp-admin/admin.php?page=nsol-custom-fields-groups" /> ); } );
	await flush();
};

beforeEach( () => {
	jest.clearAllMocks();
	window.confirm = jest.fn( () => true );
	window.scrollTo = jest.fn();
	api.config.mockResolvedValue( CONFIG );
	api.choices.mockResolvedValue( [ { value: 'page', label: 'Page' }, { value: 'post', label: 'Post' } ] );
	api.list.mockResolvedValue( [] );
} );

afterEach( async () => {
	await act( async () => root.unmount() );
	container.remove();
} );

describe( 'list view', () => {
	it( 'shows an empty state with a create button', async () => {
		await mount();
		expect( container.textContent ).toContain( 'No field groups yet' );
		await click( byText( 'button', 'Create your first field group' ) );
		expect( window.location.search ).toContain( 'group=new' );
		expect( $( '#nsol-group-title' ) ).not.toBeNull();
	} );

	it( 'lists groups, toggles status, duplicates and deletes with a refresh each time', async () => {
		const groups = [
			{ id: 1, key: 'group_aaa111', title: 'Alpha', active: true, fieldCount: 2, location: [ [ { param: 'post_type', operator: '==', value: 'page' } ] ] },
			{ id: 2, key: 'group_bbb222', title: 'Beta', active: false, fieldCount: 1, location: [] },
		];
		api.list.mockResolvedValue( groups );
		api.setActive.mockResolvedValue( {} );
		api.duplicate.mockResolvedValue( {} );
		api.remove.mockResolvedValue( {} );
		await mount();

		expect( container.textContent ).toContain( 'Alpha' );
		expect( container.textContent ).toContain( '2 fields' );
		expect( container.textContent ).toContain( '1 field' );
		expect( container.textContent ).toContain( 'Post Type = page' );
		expect( container.textContent ).toContain( 'Not shown anywhere' );

		await click( $$( '.nsol-toggle' )[ 0 ] );
		expect( api.setActive ).toHaveBeenCalledWith( 1, false );
		expect( api.list ).toHaveBeenCalledTimes( 2 );

		await click( byText( 'button', 'Duplicate' ) );
		expect( api.duplicate ).toHaveBeenCalledWith( 1 );

		await click( $$( '.button-link-delete' )[ 1 ] );
		expect( window.confirm ).toHaveBeenCalled();
		expect( api.remove ).toHaveBeenCalledWith( 2 );
	} );

	it( 'does not delete when the confirmation is declined', async () => {
		api.list.mockResolvedValue( [ { id: 1, key: 'group_aaa111', title: 'Alpha', active: true, fieldCount: 0, location: [] } ] );
		window.confirm = jest.fn( () => false );
		await mount();
		await click( $( '.button-link-delete' ) );
		expect( api.remove ).not.toHaveBeenCalled();
	} );

	it( 'persists a new order via the reorder endpoint (move buttons)', async () => {
		api.list.mockResolvedValue( [
			{ id: 1, key: 'group_aaa111', title: 'Alpha', active: true, fieldCount: 0, location: [] },
			{ id: 2, key: 'group_bbb222', title: 'Beta', active: true, fieldCount: 0, location: [] },
		] );
		api.reorder.mockResolvedValue( {} );
		await mount();
		await click( $$( '.nsol-moves button' )[ 1 ] ); // Alpha: move down.
		expect( api.reorder ).toHaveBeenCalledWith( [ 2, 1 ] );
		expect( $$( '.nsol-group-title' ).map( ( b ) => b.textContent ) ).toEqual( [ 'Beta', 'Alpha' ] );
	} );

	it( 'shows REST errors', async () => {
		api.list.mockRejectedValue( new Error( 'Sorry, you are not allowed' ) );
		await mount();
		expect( container.textContent ).toContain( 'Sorry, you are not allowed' );
	} );
} );

describe( 'editor', () => {
	it( 'builds a group, derives the field name from the label, and posts a clean payload', async () => {
		api.create.mockImplementation( async ( data ) => ( { ...data, id: 55, key: 'group_saved1' } ) );
		api.get.mockResolvedValue( { id: 55, key: 'group_saved1', title: 'Hero', description: '', active: true, menu_order: 0, location: [], position: 'normal', style: 'default', label_placement: 'top', instruction_placement: 'label', fields: [] } );
		await mount( '/wp-admin/admin.php?page=nsol-custom-fields-groups&group=new' );

		await type( $( '#nsol-group-title' ), 'Hero' );
		await click( byText( 'button', '+ Add Field' ) );
		// A newly added field opens automatically.
		expect( $( '.nsol-field-row__body' ) ).not.toBeNull();
		const label = $( '[id$="-label"]' );
		await type( label, 'Hero Title' );
		expect( $( '[id$="-name"]' ).value ).toBe( 'hero_title' );

		await click( byText( 'button', 'Save Changes' ) );
		expect( api.create ).toHaveBeenCalledTimes( 1 );
		const payload = api.create.mock.calls[ 0 ][ 0 ];
		expect( payload.title ).toBe( 'Hero' );
		expect( payload.fields ).toHaveLength( 1 );
		expect( payload.fields[ 0 ] ).toMatchObject( { label: 'Hero Title', name: 'hero_title', type: 'text' } );
		expect( payload.fields[ 0 ]._isNew ).toBeUndefined();
		expect( window.location.search ).toContain( 'group=55' );
	} );

	it( 'shows the server validation error and stays on the page', async () => {
		api.create.mockRejectedValue( new Error( 'A field group needs a title.' ) );
		await mount( '/wp-admin/admin.php?page=nsol-custom-fields-groups&group=new' );
		await click( byText( 'button', 'Save Changes' ) );
		expect( $( '.notice-error' ).textContent ).toContain( 'A field group needs a title.' );
		expect( window.location.search ).toContain( 'group=new' );
	} );

	it( 'changing the type resets type-specific settings but keeps the label', async () => {
		api.get.mockResolvedValue( {
			id: 9, key: 'group_nine99', title: 'G', description: '', active: true, menu_order: 0, location: [], position: 'normal', style: 'default', label_placement: 'top', instruction_placement: 'label',
			fields: [ { id: 1, key: 'field_aaa111', label: 'Qty', name: 'qty', type: 'text', instructions: '', required: true, wrapper: { width: '', class: '', id: '' }, default_value: 'x', placeholder: '', maxlength: 10 } ],
		} );
		await mount( '/wp-admin/admin.php?page=nsol-custom-fields-groups&group=9' );
		await click( $( '.nsol-field-row__title' ) );
		await click( $( '.nsol-type-picker__button' ) );
		await type( $( '.nsol-type-picker__popover input' ), 'num' );
		expect( $$( '.nsol-type-picker__popover li button' ) ).toHaveLength( 1 );
		await click( $( '.nsol-type-picker__popover li button' ) );

		api.update.mockImplementation( async ( id, data ) => ( { ...data, id } ) );
		await click( byText( 'button', 'Save Changes' ) );
		const sent = api.update.mock.calls[ 0 ][ 1 ].fields[ 0 ];
		expect( sent ).toMatchObject( { type: 'number', label: 'Qty', name: 'qty', required: true, id: 1, key: 'field_aaa111' } );
		expect( sent.maxlength ).toBeUndefined();
		expect( sent.default_value ).toBe( '' );
	} );

	it( 'does not rename a saved field when its label changes', async () => {
		api.get.mockResolvedValue( {
			id: 9, key: 'group_nine99', title: 'G', description: '', active: true, menu_order: 0, location: [], position: 'normal', style: 'default', label_placement: 'top', instruction_placement: 'label',
			fields: [ { id: 1, key: 'field_aaa111', label: 'Qty', name: 'qty', type: 'text', instructions: '', required: false, wrapper: { width: '', class: '', id: '' }, default_value: '', placeholder: '', maxlength: '' } ],
		} );
		await mount( '/wp-admin/admin.php?page=nsol-custom-fields-groups&group=9' );
		await click( $( '.nsol-field-row__title' ) );
		await type( $( '[id$="-label"]' ), 'Quantity' );
		expect( $( '[id$="-name"]' ).value ).toBe( 'qty' );
	} );

	it( 'duplicates and deletes fields, and reorders with the move buttons', async () => {
		api.get.mockResolvedValue( {
			id: 9, key: 'group_nine99', title: 'G', description: '', active: true, menu_order: 0, location: [], position: 'normal', style: 'default', label_placement: 'top', instruction_placement: 'label',
			fields: [
				{ id: 1, key: 'field_aaa111', label: 'A', name: 'a', type: 'text', instructions: '', required: false, wrapper: {}, default_value: '', placeholder: '', maxlength: '' },
				{ id: 2, key: 'field_bbb222', label: 'B', name: 'b', type: 'text', instructions: '', required: false, wrapper: {}, default_value: '', placeholder: '', maxlength: '' },
			],
		} );
		await mount( '/wp-admin/admin.php?page=nsol-custom-fields-groups&group=9' );
		const names = () => $$( '.nsol-field-row__title code' ).map( ( c ) => c.textContent );
		expect( names() ).toEqual( [ 'a', 'b' ] );

		await click( $$( '.nsol-field-row__actions button[aria-label="Move down"]' )[ 0 ] );
		expect( names() ).toEqual( [ 'b', 'a' ] );

		await click( byText( '.nsol-field-row__actions button', 'Duplicate' ) );
		expect( names() ).toEqual( [ 'b', 'b_copy', 'a' ] );

		await click( $$( '.nsol-field-row__actions .button-link-delete' )[ 1 ] );
		expect( names() ).toEqual( [ 'b', 'a' ] );
	} );

	it( 'edits location rules: add and group, change the parameter, remove', async () => {
		api.get.mockResolvedValue( {
			id: 9, key: 'group_nine99', title: 'G', description: '', active: true, menu_order: 0, position: 'normal', style: 'default', label_placement: 'top', instruction_placement: 'label', fields: [],
			location: [ [ { param: 'post_type', operator: '==', value: 'page' } ] ],
		} );
		api.update.mockImplementation( async ( id, data ) => ( { ...data, id } ) );
		await mount( '/wp-admin/admin.php?page=nsol-custom-fields-groups&group=9' );
		await click( byText( '[role="tab"]', 'Location' ) );
		await flush();
		expect( $$( '.nsol-rule' ) ).toHaveLength( 1 );
		expect( api.choices ).toHaveBeenCalledWith( 'post_type' );

		await click( byText( '.nsol-rule-group > button', 'and' ) );
		await click( byText( 'button', 'Add rule group (or)' ) );
		await flush();
		expect( $$( '.nsol-rule' ) ).toHaveLength( 3 );
		expect( container.textContent ).toContain( 'or' );

		await type( $$( '.nsol-rule' )[ 2 ].querySelector( 'select[aria-label="Rule parameter"]' ), 'page_template' );
		await flush();
		expect( api.choices ).toHaveBeenCalledWith( 'page_template' );

		await click( $$( '.nsol-rule .button-link-delete' )[ 1 ] );
		expect( $$( '.nsol-rule' ) ).toHaveLength( 2 );

		await click( byText( 'button', 'Save Changes' ) );
		const loc = api.update.mock.calls[ 0 ][ 1 ].location;
		expect( loc ).toHaveLength( 2 );
		expect( loc[ 0 ] ).toEqual( [ { param: 'post_type', operator: '==', value: 'page' } ] );
		expect( loc[ 1 ][ 0 ].param ).toBe( 'page_template' );
	} );

	it( 'saves group settings', async () => {
		api.get.mockResolvedValue( { id: 9, key: 'group_nine99', title: 'G', description: '', active: true, menu_order: 0, location: [], position: 'normal', style: 'default', label_placement: 'top', instruction_placement: 'label', fields: [] } );
		api.update.mockImplementation( async ( id, data ) => ( { ...data, id } ) );
		await mount( '/wp-admin/admin.php?page=nsol-custom-fields-groups&group=9' );
		await click( byText( '[role="tab"]', 'Settings' ) );
		await type( $( '#nsol-position' ), 'side' );
		await type( $( '#nsol-style' ), 'seamless' );
		await type( $( '#nsol-menu-order' ), '5' );
		await click( $( '.nsol-group-settings input[type="checkbox"]' ) );
		await click( byText( 'button', 'Save Changes' ) );
		expect( api.update.mock.calls[ 0 ][ 1 ] ).toMatchObject( { position: 'side', style: 'seamless', menu_order: 5, active: false } );
	} );

	it( 'warns about unsaved changes when leaving', async () => {
		api.get.mockResolvedValue( { id: 9, key: 'group_nine99', title: 'G', description: '', active: true, menu_order: 0, location: [], position: 'normal', style: 'default', label_placement: 'top', instruction_placement: 'label', fields: [] } );
		await mount( '/wp-admin/admin.php?page=nsol-custom-fields-groups&group=9' );
		await type( $( '#nsol-group-title' ), 'Changed' );
		window.confirm = jest.fn( () => false );
		await click( byText( 'button', 'All field groups' ) );
		expect( window.confirm ).toHaveBeenCalled();
		expect( $( '#nsol-group-title' ) ).not.toBeNull();
		window.confirm = jest.fn( () => true );
		await click( byText( 'button', 'All field groups' ) );
		expect( $( '.nsol-list' ) ).not.toBeNull();
	} );

	const groupWith = ( fields ) => ( {
		id: 9, key: 'group_nine99', title: 'G', description: '', active: true, menu_order: 0, location: [], position: 'normal', style: 'default', label_placement: 'top', instruction_placement: 'label', fields,
	} );
	const textField = ( id, key, label, name ) => ( { id, key, label, name, type: 'text', instructions: '', required: false, wrapper: {}, conditional_logic: [], default_value: '', placeholder: '', maxlength: '' } );

	it( 'edits conditional logic on a field and sends it with the group', async () => {
		api.get.mockResolvedValue( groupWith( [ textField( 1, 'field_aaa111', 'Has Video', 'has_video' ), textField( 2, 'field_bbb222', 'Video URL', 'video_url' ) ] ) );
		api.update.mockImplementation( async ( id, data ) => ( { ...data, id } ) );
		await mount( '/wp-admin/admin.php?page=nsol-custom-fields-groups&group=9' );

		await click( $$( '.nsol-field-row__title' )[ 1 ] );
		const toggle = byText( '.nsol-conditional label', 'Show this field only if' ).querySelector( 'input' );
		await click( toggle );
		expect( $$( '.nsol-conditional .nsol-rule' ) ).toHaveLength( 1 );
		// Only the sibling can be referenced, never the field itself.
		const options = $$( '.nsol-conditional .nsol-rule select' )[ 0 ].querySelectorAll( 'option' );
		expect( Array.from( options ).map( ( o ) => o.value ) ).toEqual( [ 'field_aaa111' ] );

		await type( $$( '.nsol-conditional .nsol-rule select' )[ 1 ], '==' );
		await type( $( '.nsol-conditional .nsol-rule input[type="text"]' ), 'yes' );
		await click( byText( '.nsol-conditional button', 'Add rule group' ) );
		expect( $$( '.nsol-conditional .nsol-rule' ) ).toHaveLength( 2 );

		// "has any value" needs no value input.
		await type( $$( '.nsol-conditional .nsol-rule' )[ 1 ].querySelectorAll( 'select' )[ 1 ], '!=empty' );
		expect( $$( '.nsol-conditional .nsol-rule' )[ 1 ].querySelector( 'input[type="text"]' ) ).toBeNull();

		await click( byText( 'button', 'Save Changes' ) );
		const saved = api.update.mock.calls[ 0 ][ 1 ].fields;
		expect( saved[ 0 ].conditional_logic ).toEqual( [] );
		expect( saved[ 1 ].conditional_logic ).toEqual( [
			[ { field: 'field_aaa111', operator: '==', value: 'yes' } ],
			[ { field: 'field_aaa111', operator: '!=empty', value: '' } ],
		] );
	} );

	it( 'a lone field cannot use conditional logic', async () => {
		api.get.mockResolvedValue( groupWith( [ textField( 1, 'field_aaa111', 'Only', 'only' ) ] ) );
		await mount( '/wp-admin/admin.php?page=nsol-custom-fields-groups&group=9' );
		await click( $( '.nsol-field-row__title' ) );
		expect( container.textContent ).toContain( 'Add another field to this group to use conditional logic' );
	} );

	it( 'hides settings a type does not support and edits multi-select settings', async () => {
		api.get.mockResolvedValue(
			groupWith( [
				{ id: 1, key: 'field_mmm111', label: 'Note', name: 'note', type: 'message', instructions: '', required: false, wrapper: {}, conditional_logic: [], message: 'Hi' },
				{ id: 2, key: 'field_sss222', label: 'Pick', name: 'pick', type: 'select', instructions: '', required: false, wrapper: {}, conditional_logic: [], default_value: '', choices: 'a : A', post_type: [ 'page' ] },
			] )
		);
		api.update.mockImplementation( async ( id, data ) => ( { ...data, id } ) );
		await mount( '/wp-admin/admin.php?page=nsol-custom-fields-groups&group=9' );

		await click( $$( '.nsol-field-row__title' )[ 0 ] );
		expect( container.textContent ).not.toContain( 'Required' );
		expect( container.textContent ).not.toContain( 'Default value' );
		expect( container.textContent ).not.toContain( 'Placeholder' );
		expect( container.textContent ).toContain( 'Message text' );

		await click( $$( '.nsol-field-row__title' )[ 0 ] );
		await click( $$( '.nsol-field-row__title' )[ 1 ] );
		expect( container.textContent ).toContain( 'Default value' );
		const boxes = $$( '.nsol-multiselect input[type="checkbox"]' );
		expect( boxes.map( ( b ) => b.checked ) ).toEqual( [ false, true ] );
		await click( boxes[ 0 ] );
		await click( byText( 'button', 'Save Changes' ) );
		expect( api.update.mock.calls[ 0 ][ 1 ].fields[ 1 ].post_type ).toEqual( [ 'page', 'post' ] );
	} );

	it( 'groups field types by category in the picker', async () => {
		api.get.mockResolvedValue( groupWith( [ textField( 1, 'field_aaa111', 'A', 'a' ) ] ) );
		await mount( '/wp-admin/admin.php?page=nsol-custom-fields-groups&group=9' );
		await click( $( '.nsol-field-row__title' ) );
		await click( $( '.nsol-type-picker__button' ) );
		expect( $$( '.nsol-type-picker__heading' ).map( ( h ) => h.textContent ) ).toEqual( [ 'Basic', 'Layout' ] );
		await type( $( '.nsol-type-picker__popover input' ), 'mess' );
		expect( $$( '.nsol-type-picker__heading' ).map( ( h ) => h.textContent ) ).toEqual( [ 'Layout' ] );
	} );
} );

/* ------------------------------------------------------------------ nested fields and layouts */

describe( 'nested fields', () => {
	const TEXT = CONFIG.fieldTypes[ 0 ];
	const NESTED = {
		...CONFIG,
		fieldTypes: [
			...CONFIG.fieldTypes,
			{ type: 'repeater', label: 'Repeater', category: 'layout', icon: 'dashicons-editor-table', defaults: { min: '', max: '', layout: 'block', button_label: '', collapsed: '' }, supports: { required: true, instructions: true, stores: true, sub_fields: 'fields', logic_source: false }, schema: [ { name: 'min', label: 'Minimum rows', kind: 'number', default: '' }, { name: 'collapsed', label: 'Collapsed row title', kind: 'subfield', default: '' } ] },
			{ type: 'group', label: 'Group', category: 'layout', icon: 'dashicons-screenoptions', defaults: { layout: 'block' }, supports: { required: false, instructions: true, stores: true, sub_fields: 'fields', logic_source: false }, schema: [] },
			{ type: 'flexible_content', label: 'Flexible Content', category: 'layout', icon: 'dashicons-layout', defaults: { min: '', max: '', button_label: '' }, supports: { required: true, instructions: true, stores: true, sub_fields: 'layouts', logic_source: false }, schema: [] },
		],
	};
	const base = ( fields ) => ( { id: 9, key: 'group_nine99', title: 'G', description: '', active: true, menu_order: 0, location: [], position: 'normal', style: 'default', label_placement: 'top', instruction_placement: 'label', fields } );
	const textF = ( key, label, name, extra = {} ) => ( { key, label, name, type: 'text', instructions: '', required: false, wrapper: {}, conditional_logic: [], default_value: '', placeholder: '', maxlength: '', ...extra } );
	const repF = ( subs, extra = {} ) => ( { id: 1, key: 'field_rep1', label: 'Slides', name: 'slides', type: 'repeater', instructions: '', required: false, wrapper: {}, conditional_logic: [], min: '', max: '', layout: 'block', button_label: '', collapsed: '', sub_fields: subs, ...extra } );
	const flexF = ( layouts ) => ( { id: 2, key: 'field_flex1', label: 'Sections', name: 'sections', type: 'flexible_content', instructions: '', required: false, wrapper: {}, conditional_logic: [], min: '', max: '', button_label: '', layouts } );
	const open = async ( fields ) => {
		api.config.mockResolvedValue( NESTED );
		api.get.mockResolvedValue( base( fields ) );
		api.update.mockImplementation( async ( id, data ) => ( { ...data, id } ) );
		await mount( '/wp-admin/admin.php?page=nsol-custom-fields-groups&group=9' );
	};
	const save = async () => {
		await click( byText( 'button', 'Save Changes' ) );
		return api.update.mock.calls[ api.update.mock.calls.length - 1 ][ 1 ];
	};
	const nested = () => $( '.nsol-nested' );

	it( 'edits sub fields of a repeater, names them from their labels and saves the tree', async () => {
		await open( [ repF( [] ) ] );
		await click( $( '.nsol-field-row__title' ) );
		expect( nested() ).not.toBeNull();
		expect( nested().textContent ).toContain( 'No fields yet' );

		await click( byText( '.nsol-nested button', '+ Add Field' ) );
		const label = $( '.nsol-nested [id$="-label"]' );
		await type( label, 'Slide Title' );
		expect( $( '.nsol-nested [id$="-name"]' ).value ).toBe( 'slide_title' );

		const payload = await save();
		const rep = payload.fields[ 0 ];
		expect( rep.sub_fields ).toHaveLength( 1 );
		expect( rep.sub_fields[ 0 ] ).toMatchObject( { label: 'Slide Title', name: 'slide_title', type: 'text' } );
		expect( rep.sub_fields[ 0 ]._isNew ).toBeUndefined();
	} );

	it( 'offers the sub fields as the collapsed row title', async () => {
		await open( [ repF( [ textF( 'field_a', 'Heading', 'heading' ), textF( 'field_b', 'Caption', 'caption' ) ] ) ] );
		await click( $( '.nsol-field-row__title' ) );
		const select = $$( 'select' ).find( ( s ) => s.id.endsWith( '-collapsed' ) );
		expect( Array.from( select.options ).map( ( o ) => o.value ) ).toEqual( [ '', 'field_a', 'field_b' ] );
		await type( select, 'field_b' );
		expect( ( await save() ).fields[ 0 ].collapsed ).toBe( 'field_b' );
	} );

	it( 'nests without limit: a group inside a repeater inside a group', async () => {
		await open( [ { ...repF( [] ), type: 'group', key: 'field_outer', name: 'outer', sub_fields: [ repF( [ textF( 'field_deep', 'Deep', 'deep' ) ], { key: 'field_mid', id: 5, name: 'mid' } ) ] } ] );
		await click( $( '.nsol-field-row__title' ) );
		expect( $$( '.nsol-nested' ).length ).toBe( 1 );
		await click( $$( '.nsol-nested .nsol-field-row__title' )[ 0 ] );
		expect( $$( '.nsol-nested' ).length ).toBe( 2 );
		await click( $$( '.nsol-nested .nsol-nested .nsol-field-row__title' )[ 0 ] );
		await type( $$( '.nsol-nested .nsol-nested [id$="-label"]' )[ 0 ], 'Deeper' );
		const payload = await save();
		expect( payload.fields[ 0 ].sub_fields[ 0 ].sub_fields[ 0 ].label ).toBe( 'Deeper' );
	} );

	it( 'conditional logic inside a repeater can only see its sibling sub fields, not containers', async () => {
		await open( [
			textF( 'field_top', 'Top', 'top' ),
			repF( [ textF( 'field_a', 'A', 'a' ), textF( 'field_b', 'B', 'b' ), repF( [], { key: 'field_inner', name: 'inner', id: 7 } ) ] ),
		] );
		await click( $$( '.nsol-field-row__title' )[ 1 ] );
		await click( $$( '.nsol-nested .nsol-field-row__title' )[ 1 ] ); // sub field B
		const toggle = byText( '.nsol-nested .nsol-conditional label', 'Show this field only if' ).querySelector( 'input' );
		await click( toggle );
		const options = Array.from( $( '.nsol-nested .nsol-conditional .nsol-rule select' ).querySelectorAll( 'option' ) ).map( ( o ) => o.value );
		expect( options ).toEqual( [ 'field_a' ] ); // not field_top (other level), not itself, not the nested repeater
	} );

	it( 'changing between repeater and group keeps the sub fields; changing to a plain type asks first', async () => {
		await open( [ repF( [ textF( 'field_a', 'A', 'a' ) ] ) ] );
		await click( $( '.nsol-field-row__title' ) );
		const pick = async ( label ) => {
			await click( $( '.nsol-type-picker__button' ) );
			await click( byText( '.nsol-type-picker__popover li button', label ) );
		};

		await pick( 'Group' );
		let payload = await save();
		expect( payload.fields[ 0 ].type ).toBe( 'group' );
		expect( payload.fields[ 0 ].sub_fields ).toHaveLength( 1 );

		window.confirm = jest.fn( () => false );
		await pick( 'Text' );
		expect( window.confirm ).toHaveBeenCalled();
		payload = await save();
		expect( payload.fields[ 0 ].type ).toBe( 'group' ); // declined

		window.confirm = jest.fn( () => true );
		await pick( 'Text' );
		payload = await save();
		expect( payload.fields[ 0 ].type ).toBe( 'text' );
		expect( payload.fields[ 0 ].sub_fields ).toBeUndefined();
	} );

	it( 'duplicating a container copies everything inside with fresh keys', async () => {
		await open( [ repF( [ textF( 'field_a', 'A', 'a' ), textF( 'field_b', 'B', 'b', { conditional_logic: [ [ { field: 'field_a', operator: '==', value: 'x' } ] ] } ) ] ) ] );
		await click( byText( '.nsol-field-row__actions button', 'Duplicate' ) );
		const fields = ( await save() ).fields;
		expect( fields ).toHaveLength( 2 );
		const [ orig, copy ] = fields;
		expect( copy.name ).toBe( 'slides_copy' );
		expect( copy.key ).not.toBe( orig.key );
		const subKeys = [ ...orig.sub_fields, ...copy.sub_fields ].map( ( f ) => f.key );
		expect( new Set( subKeys ).size ).toBe( 4 );
		// The copy's rule points at the copy's own sibling, not at the original's.
		expect( copy.sub_fields[ 1 ].conditional_logic[ 0 ][ 0 ].field ).toBe( copy.sub_fields[ 0 ].key );
		expect( orig.sub_fields[ 1 ].conditional_logic[ 0 ][ 0 ].field ).toBe( 'field_a' );
		expect( copy.id ).toBeUndefined();
		expect( copy.sub_fields[ 0 ].id ).toBeUndefined();
	} );
} );

describe( 'flexible content layouts', () => {
	const NESTED = {
		...CONFIG,
		fieldTypes: [
			...CONFIG.fieldTypes,
			{ type: 'flexible_content', label: 'Flexible Content', category: 'layout', icon: 'dashicons-layout', defaults: { min: '', max: '', button_label: '' }, supports: { required: true, instructions: true, stores: true, sub_fields: 'layouts', logic_source: false }, schema: [] },
		],
	};
	const textF = ( key, label, name, extra = {} ) => ( { key, label, name, type: 'text', instructions: '', required: false, wrapper: {}, conditional_logic: [], default_value: '', placeholder: '', maxlength: '', ...extra } );
	const layout = ( key, label, name, subs = [], extra = {} ) => ( { key, label, name, display: 'block', min: '', max: '', sub_fields: subs, ...extra } );
	const flex = ( layouts ) => ( { id: 2, key: 'field_flex1', label: 'Sections', name: 'sections', type: 'flexible_content', instructions: '', required: false, wrapper: {}, conditional_logic: [], min: '', max: '', button_label: '', layouts } );
	const open = async ( layouts ) => {
		api.config.mockResolvedValue( NESTED );
		api.get.mockResolvedValue( { id: 9, key: 'group_nine99', title: 'G', description: '', active: true, menu_order: 0, location: [], position: 'normal', style: 'default', label_placement: 'top', instruction_placement: 'label', fields: [ flex( layouts ) ] } );
		api.update.mockImplementation( async ( id, data ) => ( { ...data, id } ) );
		await mount( '/wp-admin/admin.php?page=nsol-custom-fields-groups&group=9' );
		await click( $( '.nsol-field-row__title' ) );
	};
	const save = async () => {
		await click( byText( 'button', 'Save Changes' ) );
		return api.update.mock.calls[ api.update.mock.calls.length - 1 ][ 1 ].fields[ 0 ];
	};
	const layoutRows = () => $$( '.nsol-layout' );

	it( 'creates a layout, names it from its label, adds fields to it and saves it', async () => {
		await open( [] );
		expect( container.textContent ).toContain( 'No layouts yet' );
		await click( byText( 'button', '+ Add Layout' ) );
		expect( layoutRows() ).toHaveLength( 1 );
		await type( $( '.nsol-layout [id$="-label"]' ), 'Hero Banner' );
		expect( $( '.nsol-layout [id$="-name"]' ).value ).toBe( 'hero_banner' );
		await type( $( '.nsol-layout [id$="-max"]' ), '1' );
		await click( byText( '.nsol-layout .nsol-fields button', '+ Add Field' ) );
		await type( $( '.nsol-layout .nsol-field-row [id$="-label"]' ), 'Heading' );

		const saved = await save();
		expect( saved.layouts ).toHaveLength( 1 );
		expect( saved.layouts[ 0 ] ).toMatchObject( { label: 'Hero Banner', name: 'hero_banner', max: '1', display: 'block' } );
		expect( saved.layouts[ 0 ].key ).toMatch( /^layout_nsol/ );
		expect( saved.layouts[ 0 ]._isNew ).toBeUndefined();
		expect( saved.layouts[ 0 ].sub_fields[ 0 ] ).toMatchObject( { label: 'Heading', name: 'heading' } );
		expect( saved.layouts[ 0 ].sub_fields[ 0 ]._isNew ).toBeUndefined();
	} );

	it( 'does not rename a saved layout when its label changes', async () => {
		await open( [ layout( 'layout_one1', 'One', 'one' ) ] );
		await click( $( '.nsol-layout__title' ) );
		await type( $( '.nsol-layout [id$="-label"]' ), 'Uno' );
		expect( $( '.nsol-layout [id$="-name"]' ).value ).toBe( 'one' );
	} );

	it( 'reorders layouts with the buttons', async () => {
		await open( [ layout( 'layout_a1', 'A', 'a' ), layout( 'layout_b1', 'B', 'b' ) ] );
		await click( $$( '.nsol-layout__header button[aria-label="Move layout down"]' )[ 0 ] );
		const saved = await save();
		expect( saved.layouts.map( ( l ) => l.name ) ).toEqual( [ 'b', 'a' ] );
	} );

	it( 'duplicates a layout with new keys for it and every field inside', async () => {
		await open( [ layout( 'layout_a1', 'Hero', 'hero', [ textF( 'field_h', 'Heading', 'heading' ) ] ) ] );
		await click( byText( '.nsol-layout__header button', 'Duplicate' ) );
		const saved = await save();
		expect( saved.layouts ).toHaveLength( 2 );
		const [ a, b ] = saved.layouts;
		expect( b.name ).toBe( 'hero_copy' );
		expect( b.label ).toBe( 'Hero (copy)' );
		expect( b.key ).not.toBe( a.key );
		expect( b.sub_fields[ 0 ].key ).not.toBe( a.sub_fields[ 0 ].key );
		expect( b.sub_fields[ 0 ].name ).toBe( 'heading' );
	} );

	it( 'asks before deleting a layout that has fields, deletes empty ones straight away', async () => {
		await open( [ layout( 'layout_a1', 'A', 'a', [ textF( 'field_x', 'X', 'x' ) ] ), layout( 'layout_b1', 'B', 'b' ) ] );
		window.confirm = jest.fn( () => false );
		await click( $$( '.nsol-layout__header .button-link-delete' )[ 0 ] );
		expect( window.confirm ).toHaveBeenCalledTimes( 1 );
		expect( layoutRows() ).toHaveLength( 2 );
		await click( $$( '.nsol-layout__header .button-link-delete' )[ 1 ] );
		expect( window.confirm ).toHaveBeenCalledTimes( 1 ); // empty layout: no prompt
		expect( layoutRows() ).toHaveLength( 1 );
		window.confirm = jest.fn( () => true );
		await click( $( '.nsol-layout__header .button-link-delete' ) );
		expect( layoutRows() ).toHaveLength( 0 );
	} );

	it( 'fields inside layouts support conditional logic among themselves', async () => {
		await open( [ layout( 'layout_a1', 'A', 'a', [ textF( 'field_p', 'P', 'p' ), textF( 'field_q', 'Q', 'q' ) ] ) ] );
		await click( $( '.nsol-layout__title' ) );
		await click( $$( '.nsol-layout .nsol-field-row__title' )[ 1 ] );
		await click( byText( '.nsol-layout .nsol-conditional label', 'Show this field only if' ).querySelector( 'input' ) );
		const options = Array.from( $( '.nsol-layout .nsol-conditional .nsol-rule select' ).querySelectorAll( 'option' ) ).map( ( o ) => o.value );
		expect( options ).toEqual( [ 'field_p' ] );
	} );
} );

describe( 'accessibility', () => {
	it( 'the empty list, the list of groups and the editor with an open field have no unlabeled controls', async () => {
		await mount();
		expect( accessibilityProblems( container ) ).toEqual( [] );
		await act( async () => root.unmount() );
		container.remove();

		api.list.mockResolvedValue( [
			{ id: 1, key: 'group_aaa111', title: 'Alpha', active: true, fieldCount: 2, location: [ [ { param: 'post_type', operator: '==', value: 'page' } ] ] },
			{ id: 2, key: 'group_bbb222', title: 'Beta', active: false, fieldCount: 1, location: [] },
		] );
		await mount();
		expect( accessibilityProblems( container ) ).toEqual( [] );
		await act( async () => root.unmount() );
		container.remove();

		api.list.mockResolvedValue( [] );
		await mount( '/wp-admin/admin.php?page=nsol-custom-fields-groups&group=new' );
		await click( byText( 'button', '+ Add Field' ) );
		expect( $( '.nsol-field-row__body' ) ).not.toBeNull();
		expect( accessibilityProblems( container ) ).toEqual( [] );
	} );
} );

describe( 'usability', () => {
	const GROUPS = [
		{ id: 1, key: 'group_aaa111', title: 'Hero section', description: 'Landing pages', active: true, fieldCount: 2, location: [ [ { param: 'post_type', operator: '==', value: 'page' } ] ] },
		{ id: 2, key: 'group_bbb222', title: 'Author box', active: false, fieldCount: 1, location: [] },
		{ id: 3, key: 'group_ccc333', title: 'Product specs', active: true, fieldCount: 5, location: [] },
	];
	const editable = ( fields ) => ( { id: 9, key: 'group_nine99', title: 'G', description: '', active: true, menu_order: 0, location: [ [ { param: 'post_type', operator: '==', value: 'page' } ] ], position: 'normal', style: 'default', label_placement: 'top', instruction_placement: 'label', fields } );
	const textF = ( key, label, name ) => ( { key, label, name, type: 'text', instructions: '', required: false, wrapper: {}, conditional_logic: [], default_value: '', placeholder: '', maxlength: '' } );
	const press = ( target, init ) => act( async () => target.dispatchEvent( new KeyboardEvent( 'keydown', { bubbles: true, ...init } ) ) );

	it( 'filters the list by status and searches by title, key or description', async () => {
		api.list.mockResolvedValue( GROUPS );
		await mount();
		const titles = () => $$( '.nsol-group-title' ).map( ( b ) => b.textContent );
		expect( titles() ).toEqual( [ 'Hero section', 'Author box', 'Product specs' ] );
		expect( byText( '.nsol-filters button', 'Active' ).textContent ).toContain( '(2)' );

		await click( byText( '.nsol-filters button', 'Inactive' ) );
		expect( titles() ).toEqual( [ 'Author box' ] );
		// Reordering is switched off while filtered (the order would be meaningless).
		expect( $$( '.nsol-moves button' ) ).toHaveLength( 0 );

		await click( byText( '.nsol-filters button', 'All' ) );
		await type( $( '#nsol-group-search' ), 'landing' );
		expect( titles() ).toEqual( [ 'Hero section' ] );
		await type( $( '#nsol-group-search' ), 'ccc333' );
		expect( titles() ).toEqual( [ 'Product specs' ] );
		await type( $( '#nsol-group-search' ), 'nothing like this' );
		expect( container.textContent ).toContain( 'No field groups match' );
		await click( byText( 'button', 'Clear filters' ) );
		expect( titles() ).toHaveLength( 3 );
		expect( $$( '.nsol-moves button' ).length ).toBeGreaterThan( 0 );
	} );

	it( 'saves with Ctrl+S and Cmd+S, and shows the save state', async () => {
		api.get.mockResolvedValue( editable( [ textF( 'field_a1', 'A', 'a' ) ] ) );
		api.update.mockImplementation( async ( id, data ) => ( { ...data, id } ) );
		await mount( '/wp-admin/admin.php?page=nsol-custom-fields-groups&group=9' );
		expect( $( '.nsol-appbar__state' ).textContent ).toContain( 'All changes saved' );
		await type( $( '#nsol-group-title' ), 'Renamed' );
		expect( $( '.nsol-appbar__state' ).textContent ).toContain( 'Unsaved changes' );

		await press( window, { key: 's', ctrlKey: true } );
		await flush();
		expect( api.update ).toHaveBeenCalledTimes( 1 );
		expect( api.update.mock.calls[ 0 ][ 1 ].title ).toBe( 'Renamed' );
		expect( $( '.nsol-appbar__state' ).textContent ).toContain( 'All changes saved' );

		await press( window, { key: 's', metaKey: true } );
		await flush();
		expect( api.update ).toHaveBeenCalledTimes( 2 );
		// Plain "s" is just typing.
		await press( window, { key: 's' } );
		expect( api.update ).toHaveBeenCalledTimes( 2 );
	} );

	it( 'counts fields (nested ones too) and location rules on the tabs and in the summary', async () => {
		const rep = { ...textF( 'field_r1', 'Rows', 'rows' ), type: 'repeater', sub_fields: [ textF( 'field_s1', 'S1', 's1' ), textF( 'field_s2', 'S2', 's2' ) ] };
		api.get.mockResolvedValue( editable( [ textF( 'field_a1', 'A', 'a' ), rep ] ) );
		await mount( '/wp-admin/admin.php?page=nsol-custom-fields-groups&group=9' );
		expect( byText( '[role="tab"]', 'Fields' ).querySelector( '.nsol-tab-count' ).textContent ).toBe( '4' );
		expect( byText( '[role="tab"]', 'Location' ).querySelector( '.nsol-tab-count' ).textContent ).toBe( '1' );
		expect( $( '.nsol-summary' ).textContent ).toContain( '4 fields' );
		expect( $( '.nsol-summary' ).textContent ).toContain( 'Post Type = page' );
		await click( byText( '.nsol-summary button', 'Change' ) );
		expect( byText( '[role="tab"]', 'Location' ).getAttribute( 'aria-selected' ) ).toBe( 'true' );
	} );

	it( 'chooses a field type with the keyboard', async () => {
		api.get.mockResolvedValue( editable( [ textF( 'field_a1', 'Qty', 'qty' ) ] ) );
		await mount( '/wp-admin/admin.php?page=nsol-custom-fields-groups&group=9' );
		await click( $( '.nsol-field-row__title' ) );
		await click( $( '.nsol-type-picker__button' ) );
		const search = $( '.nsol-type-picker__popover input' );
		// The grid runs Text, Number, Select (basic), then Message (layout): Right moves one step.
		await press( search, { key: 'ArrowRight' } );
		expect( $( '.nsol-type-picker__popover button.is-active' ).textContent ).toContain( 'Number' );
		await press( search, { key: 'Enter' } );
		expect( $( '.nsol-type-picker__popover' ) ).toBeNull();
		expect( $( '.nsol-type-picker__button' ).textContent ).toContain( 'Number' );
		expect( $( '.nsol-type-picker__button' ) ).toBe( document.activeElement );
	} );

	it( 'copies the theme code for a field and the field key', async () => {
		const writeText = jest.fn( () => Promise.resolve() );
		Object.defineProperty( window.navigator, 'clipboard', { value: { writeText }, configurable: true } );
		api.get.mockResolvedValue( editable( [ textF( 'field_a1', 'Qty', 'qty' ) ] ) );
		await mount( '/wp-admin/admin.php?page=nsol-custom-fields-groups&group=9' );
		await click( $( '.nsol-field-row__title' ) );
		await click( byText( '.nsol-name-hint .nsol-copy', "nsol_get_field( 'qty' )" ) );
		expect( writeText ).toHaveBeenCalledWith( "nsol_get_field( 'qty' )" );
		expect( $( '.nsol-name-hint .nsol-copy' ).textContent ).toContain( 'Copied' );
		await click( byText( '.nsol-field-row__foot .nsol-copy', 'field_a1' ) );
		expect( writeText ).toHaveBeenLastCalledWith( 'field_a1' );
		Object.defineProperty( window.navigator, 'clipboard', { value: undefined, configurable: true } );
	} );

	it( 'keeps conditional logic and presentation folded until they are used, and flags fields that have logic', async () => {
		const withLogic = { ...textF( 'field_b1', 'B', 'b' ), conditional_logic: [ [ { field: 'field_a1', operator: '!=empty', value: '' } ] ] };
		api.get.mockResolvedValue( editable( [ textF( 'field_a1', 'A', 'a' ), withLogic ] ) );
		await mount( '/wp-admin/admin.php?page=nsol-custom-fields-groups&group=9' );
		expect( $$( '.nsol-field-row' )[ 1 ].querySelector( '.nsol-field-row__flags .nsol-pill' ) ).not.toBeNull();
		await click( $$( '.nsol-field-row__title' )[ 0 ] );
		expect( $$( 'details.nsol-fold' ).map( ( d ) => d.open ) ).toEqual( [ false, false ] );
		await click( $$( '.nsol-field-row__title' )[ 1 ] );
		expect( $$( 'details.nsol-fold' )[ 0 ].open ).toBe( true );
		await click( byText( '.nsol-field-row__foot button', 'Close field' ) );
		expect( $( '.nsol-field-row__body' ) ).toBeNull();
	} );
} );
