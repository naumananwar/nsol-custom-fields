import { createRoot } from '@wordpress/element';
import { act } from 'react';
import App, { readIdParam } from '../App';
import { api } from '../api';
import { accessibilityProblems } from '../../__utils__/a11y';
import { identifierFrom, isFieldVisible } from '../util';

jest.mock( '../api', () => ( {
	api: { config: jest.fn(), list: jest.fn(), get: jest.fn(), create: jest.fn(), update: jest.fn(), remove: jest.fn(), duplicate: jest.fn(), setActive: jest.fn() },
} ) );

globalThis.IS_REACT_ACT_ENVIRONMENT = true;

const POST_TYPES = {
	slug: 'post-types',
	label: 'Post Type',
	plural: 'Post Types',
	identifier: 'key',
	defaults: { key: '', plural: '', singular: '', has_archive: 'default', archive_slug: '', supports: [ 'title', 'editor' ], labels: {}, public: true, menu_icon: '' },
	sections: [
		{
			id: 'general',
			label: 'General',
			fields: [
				{ name: 'key', label: 'Post type key', kind: 'slug', max: 20, default: '', instructions: 'Lowercase letters.' },
				{ name: 'plural', label: 'Plural label', kind: 'text', required: true, default: '' },
				{ name: 'singular', label: 'Singular label', kind: 'text', required: true, default: '' },
				{ name: 'public', label: 'Public', kind: 'checkbox', default: true },
				{ name: 'menu_icon', label: 'Menu icon', kind: 'icon', default: '' },
			],
		},
		{
			id: 'supports',
			label: 'Supports',
			fields: [ { name: 'supports', label: 'Editor features', kind: 'multiselect', choices: { title: 'Title', editor: 'Editor', thumbnail: 'Featured Image' }, default: [] } ],
		},
		{
			id: 'archive',
			label: 'Archive',
			fields: [
				{ name: 'has_archive', label: 'Archive', kind: 'select', default: 'default', choices: { none: 'No archive', default: 'Default', custom: 'Custom slug' } },
				{ name: 'archive_slug', label: 'Archive slug', kind: 'slug', default: '', show_if: { field: 'has_archive', in: [ 'custom' ] } },
			],
		},
		{
			id: 'labels',
			label: 'Labels',
			fields: [ { name: 'labels', label: 'Custom labels', kind: 'labels', choices: { add_new: 'add_new', edit_item: 'edit_item' }, default: {} } ],
		},
	],
};
const OPTIONS = {
	slug: 'options-pages',
	label: 'Options Page',
	plural: 'Options Pages',
	identifier: 'slug',
	defaults: { slug: '', page_title: '', parent_slug: '' },
	sections: [ { id: 'general', label: 'General', fields: [ { name: 'slug', label: 'Menu slug', kind: 'slug', max: 64, default: '' }, { name: 'page_title', label: 'Page title', kind: 'text', required: true, default: '' }, { name: 'parent_slug', label: 'Parent menu', kind: 'text', default: '', suggestions: { 'options-general.php': 'Settings' } } ] } ],
};
const BLOCKS = {
	slug: 'blocks',
	label: 'Block',
	plural: 'Blocks',
	identifier: 'name',
	defaults: { title: '', name: '' },
	sections: [ { id: 'general', label: 'General', fields: [ { name: 'title', label: 'Title', kind: 'text', required: true, default: '' }, { name: 'name', label: 'Block name', kind: 'slug', max: 60, default: '' } ] } ],
};
const ALL = { 'post-types': POST_TYPES, 'options-pages': OPTIONS, blocks: BLOCKS };

let container;
let root;
const $ = ( s ) => container.querySelector( s );
const $$ = ( s ) => Array.from( container.querySelectorAll( s ) );
const byText = ( sel, text ) => $$( sel ).find( ( el ) => el.textContent.trim().includes( text ) );
const flush = () => act( async () => { await new Promise( ( r ) => setTimeout( r, 0 ) ); } );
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

const mount = async ( kindSlug, url = '/wp-admin/admin.php?page=nsol-custom-fields-x' ) => {
	window.history.replaceState( {}, '', url );
	container = document.createElement( 'div' );
	document.body.appendChild( container );
	root = createRoot( container );
	await act( async () => { root.render( <App kindSlug={ kindSlug } pageUrl="/wp-admin/admin.php?page=nsol-custom-fields-x" fieldGroupsUrl="/wp-admin/admin.php?page=groups" /> ); } );
	await flush();
};

beforeEach( () => {
	jest.clearAllMocks();
	window.confirm = jest.fn( () => true );
	window.scrollTo = jest.fn();
	api.config.mockResolvedValue( ALL );
	api.list.mockResolvedValue( [] );
} );

afterEach( async () => {
	if ( root ) {
		await act( async () => root.unmount() );
		container.remove();
		root = undefined;
		container = undefined;
	}
} );

describe( 'helpers', () => {
	it( 'identifierFrom builds slugs for each separator and length', () => {
		expect( identifierFrom( 'Book Reviews!' ) ).toBe( 'book_reviews' );
		expect( identifierFrom( 'Theme Settings', { separator: '-' } ) ).toBe( 'theme-settings' );
		expect( identifierFrom( 'Café Münü' ) ).toBe( 'cafe_munu' );
		expect( identifierFrom( 'A very long post type label here', { max: 10 } ) ).toBe( 'a_very_lon' );
		expect( identifierFrom( 'Ends with 20 ch_', { max: 5 } ) ).toBe( 'ends' );
		expect( identifierFrom( '!!!' ) ).toBe( '' );
	} );
	it( 'isFieldVisible follows show_if', () => {
		const field = { show_if: { field: 'has_archive', in: [ 'custom' ] } };
		expect( isFieldVisible( field, { has_archive: 'custom' } ) ).toBe( true );
		expect( isFieldVisible( field, { has_archive: 'default' } ) ).toBe( false );
		expect( isFieldVisible( {}, {} ) ).toBe( true );
	} );
	it( 'readIdParam', () => {
		expect( readIdParam( '?page=x&id=new' ) ).toBe( 'new' );
		expect( readIdParam( '?id=12' ) ).toBe( 12 );
		expect( readIdParam( '?id=0' ) ).toBeNull();
		expect( readIdParam( '?id=abc' ) ).toBeNull();
		expect( readIdParam( '' ) ).toBeNull();
	} );
} );

describe( 'list', () => {
	it( 'shows an empty state', async () => {
		await mount( 'post-types' );
		expect( container.textContent ).toContain( 'No post types defined yet' );
		await click( byText( 'button', 'Create your first post type' ) );
		expect( window.location.search ).toContain( 'id=new' );
	} );

	it( 'distinguishes admin definitions from code registrations, and only offers actions for the former', async () => {
		api.list.mockResolvedValue( [
			{ id: 4, identifier: 'book', title: 'Books', active: true, source: 'db' },
			{ id: 0, identifier: 'movie', title: 'Movies', active: true, source: 'local' },
			{ id: 0, identifier: 'hero', title: 'Hero', active: true, source: 'json' },
		] );
		await mount( 'post-types' );
		expect( $$( 'tbody tr' ) ).toHaveLength( 3 );
		expect( $$( 'tbody tr' )[ 0 ].textContent ).toContain( 'Admin' );
		expect( $$( 'tbody tr' )[ 1 ].textContent ).toContain( 'Code' );
		expect( $$( 'tbody tr' )[ 1 ].textContent ).toContain( 'Registered in code' );
		expect( $$( 'tbody tr' )[ 2 ].textContent ).toContain( 'block.json' );
		expect( $$( 'tbody tr' )[ 1 ].querySelectorAll( 'button' ) ).toHaveLength( 0 );
		expect( $$( '.nsol-toggle' ) ).toHaveLength( 1 );
	} );

	it( 'toggles, duplicates and deletes (after confirming) with a refresh each time', async () => {
		api.list.mockResolvedValue( [ { id: 4, identifier: 'book', title: 'Books', active: true, source: 'db' } ] );
		api.setActive.mockResolvedValue( {} );
		api.duplicate.mockResolvedValue( {} );
		api.remove.mockResolvedValue( {} );
		await mount( 'post-types' );
		await click( $( '.nsol-toggle' ) );
		expect( api.setActive ).toHaveBeenCalledWith( 'post-types', 4, false );
		await click( byText( 'button', 'Duplicate' ) );
		expect( api.duplicate ).toHaveBeenCalledWith( 'post-types', 4 );
		window.confirm = jest.fn( () => false );
		await click( $( '.button-link-delete' ) );
		expect( api.remove ).not.toHaveBeenCalled();
		window.confirm = jest.fn( () => true );
		await click( $( '.button-link-delete' ) );
		expect( api.remove ).toHaveBeenCalledWith( 'post-types', 4 );
		expect( api.list ).toHaveBeenCalledTimes( 4 );
	} );

	it( 'shows errors from the server', async () => {
		api.list.mockRejectedValue( new Error( 'Sorry, nope' ) );
		await mount( 'post-types' );
		expect( container.textContent ).toContain( 'Sorry, nope' );
	} );

	it( 'reports an unknown kind', async () => {
		await mount( 'nonsense' );
		expect( container.textContent ).toContain( 'Unknown definition type' );
	} );
} );

describe( 'editor', () => {
	it( 'derives the key from the plural label until the key is edited by hand', async () => {
		await mount( 'post-types', '/wp-admin/admin.php?page=x&id=new' );
		await type( $( '#nsol-def-post-types-plural' ), 'Book Reviews' );
		expect( $( '#nsol-def-post-types-key' ).value ).toBe( 'book_reviews' );
		await type( $( '#nsol-def-post-types-key' ), 'reviews' );
		await type( $( '#nsol-def-post-types-plural' ), 'Book Reviews Archive' );
		expect( $( '#nsol-def-post-types-key' ).value ).toBe( 'reviews' );
	} );

	it( 'respects the maximum length of the key when deriving it', async () => {
		await mount( 'post-types', '/wp-admin/admin.php?page=x&id=new' );
		await type( $( '#nsol-def-post-types-plural' ), 'A really quite long plural label' );
		expect( $( '#nsol-def-post-types-key' ).value.length ).toBeLessThanOrEqual( 20 );
	} );

	it( 'uses dashes for options pages and blocks', async () => {
		await mount( 'options-pages', '/wp-admin/admin.php?page=x&id=new' );
		await type( $( '#nsol-def-options-pages-page_title' ), 'Theme Settings' );
		expect( $( '#nsol-def-options-pages-slug' ).value ).toBe( 'theme-settings' );
		await act( async () => root.unmount() );
		container.remove();
		root = undefined;
		await mount( 'blocks', '/wp-admin/admin.php?page=x&id=new' );
		await type( $( '#nsol-def-blocks-title' ), 'Hero Banner' );
		expect( $( '#nsol-def-blocks-name' ).value ).toBe( 'hero-banner' );
	} );

	it( 'lower-cases typed identifiers', async () => {
		await mount( 'post-types', '/wp-admin/admin.php?page=x&id=new' );
		await type( $( '#nsol-def-post-types-key' ), 'MyType' );
		expect( $( '#nsol-def-post-types-key' ).value ).toBe( 'mytype' );
	} );

	it( 'edits checkboxes, multi-selects and labels, and saves exactly what was entered', async () => {
		api.create.mockImplementation( async ( kind, data ) => ( { ...data, id: 31 } ) );
		api.get.mockResolvedValue( { id: 31, key: 'book', plural: 'Books', singular: 'Book', active: true, public: true, supports: [ 'title' ], has_archive: 'default', archive_slug: '', labels: {}, menu_icon: '' } );
		await mount( 'post-types', '/wp-admin/admin.php?page=x&id=new' );
		await type( $( '#nsol-def-post-types-plural' ), 'Books' );
		await type( $( '#nsol-def-post-types-singular' ), 'Book' );
		await type( $( '#nsol-def-post-types-menu_icon' ), 'dashicons-book' );
		await click( $( '#nsol-def-post-types-public' ) );

		await click( byText( '[role="tab"]', 'Supports' ) );
		await click( $$( '.nsol-multiselect input' )[ 2 ] ); // Featured Image
		await click( byText( '[role="tab"]', 'Labels' ) );
		await type( $( '#nsol-def-post-types-labels-add_new' ), 'Add a book' );

		await click( byText( 'button', 'Save Changes' ) );
		expect( api.create ).toHaveBeenCalledTimes( 1 );
		const [ kind, body ] = api.create.mock.calls[ 0 ];
		expect( kind ).toBe( 'post-types' );
		expect( body ).toMatchObject( { key: 'books', plural: 'Books', singular: 'Book', public: false, menu_icon: 'dashicons-book', supports: [ 'title', 'editor', 'thumbnail' ], labels: { add_new: 'Add a book' }, active: true } );
		expect( window.location.search ).toContain( 'id=31' );
	} );

	it( 'removes a label again when it is cleared', async () => {
		api.update.mockImplementation( async ( kind, id, data ) => ( { ...data, id } ) );
		api.get.mockResolvedValue( { id: 8, key: 'book', plural: 'Books', singular: 'Book', active: true, public: true, supports: [], has_archive: 'default', archive_slug: '', labels: { add_new: 'x', edit_item: 'y' }, menu_icon: '' } );
		await mount( 'post-types', '/wp-admin/admin.php?page=x&id=8' );
		await click( byText( '[role="tab"]', 'Labels' ) );
		await type( $( '#nsol-def-post-types-labels-add_new' ), '' );
		await click( byText( 'button', 'Save Changes' ) );
		expect( api.update.mock.calls[ 0 ][ 2 ].labels ).toEqual( { edit_item: 'y' } );
	} );

	it( 'shows a setting only when its show_if rule holds', async () => {
		await mount( 'post-types', '/wp-admin/admin.php?page=x&id=new' );
		await click( byText( '[role="tab"]', 'Archive' ) );
		expect( $( '#nsol-def-post-types-archive_slug' ) ).toBeNull();
		await type( $( '#nsol-def-post-types-has_archive' ), 'custom' );
		expect( $( '#nsol-def-post-types-archive_slug' ) ).not.toBeNull();
	} );

	it( 'offers icon and parent suggestions', async () => {
		await mount( 'post-types', '/wp-admin/admin.php?page=x&id=new' );
		expect( $$( '#nsol-def-post-types-menu_icon-icons option' ).some( ( o ) => o.value === 'dashicons-book' ) ).toBe( true );
		await act( async () => root.unmount() );
		container.remove();
		root = undefined;
		await mount( 'options-pages', '/wp-admin/admin.php?page=x&id=new' );
		expect( $$( '#nsol-def-options-pages-parent_slug-suggestions option' ).map( ( o ) => o.value ) ).toEqual( [ 'options-general.php' ] );
	} );

	it( 'shows the server validation error and stays on the form', async () => {
		api.create.mockRejectedValue( new Error( '"post" is reserved by WordPress.' ) );
		await mount( 'post-types', '/wp-admin/admin.php?page=x&id=new' );
		await click( byText( 'button', 'Save Changes' ) );
		expect( $( '.notice-error' ).textContent ).toContain( 'reserved' );
		expect( window.location.search ).toContain( 'id=new' );
	} );

	it( 'updates an existing definition and warns when its identifier is edited', async () => {
		api.update.mockImplementation( async ( kind, id, data ) => ( { ...data, id } ) );
		api.get.mockResolvedValue( { id: 8, key: 'book', plural: 'Books', singular: 'Book', active: true, public: true, supports: [], has_archive: 'default', archive_slug: '', labels: {}, menu_icon: '' } );
		await mount( 'post-types', '/wp-admin/admin.php?page=x&id=8' );
		expect( container.textContent ).toContain( 'detaches it from content' );
		await type( $( '#nsol-def-post-types-plural' ), 'Novels' );
		expect( $( '#nsol-def-post-types-key' ).value ).toBe( 'book' ); // a saved key never follows the label
		await click( byText( 'button', 'Save Changes' ) );
		expect( api.update ).toHaveBeenCalledWith( 'post-types', 8, expect.objectContaining( { plural: 'Novels', key: 'book' } ) );
		expect( $( '[role="status"]' ).textContent ).toContain( 'Saved' );
	} );

	it( 'can save as inactive', async () => {
		api.create.mockImplementation( async ( kind, data ) => ( { ...data, id: 2 } ) );
		api.get.mockResolvedValue( { id: 2, key: 'x', plural: 'X', singular: 'X', active: false, supports: [], labels: {}, has_archive: 'default', archive_slug: '', menu_icon: '' } );
		await mount( 'post-types', '/wp-admin/admin.php?page=x&id=new' );
		await click( byText( 'label', 'Active' ).querySelector( 'input' ) );
		await click( byText( 'button', 'Save Changes' ) );
		expect( api.create.mock.calls[ 0 ][ 1 ].active ).toBe( false );
	} );

	it( 'warns about unsaved changes when leaving', async () => {
		await mount( 'post-types', '/wp-admin/admin.php?page=x&id=new' );
		await type( $( '#nsol-def-post-types-plural' ), 'Things' );
		window.confirm = jest.fn( () => false );
		await click( byText( 'button', 'Post Types' ) );
		expect( window.confirm ).toHaveBeenCalled();
		expect( $( '#nsol-def-post-types-plural' ) ).not.toBeNull();
		window.confirm = jest.fn( () => true );
		await click( byText( 'button', 'Post Types' ) );
		expect( $( '.nsol-list' ) ).not.toBeNull();
	} );

	it( 'links options pages and blocks to the field group location rule', async () => {
		api.get.mockResolvedValue( { id: 3, slug: 'theme', page_title: 'Theme', parent_slug: '', active: true } );
		await mount( 'options-pages', '/wp-admin/admin.php?page=x&id=3' );
		expect( container.textContent ).toContain( 'Options Page is equal to' );
		expect( $( 'a[href="/wp-admin/admin.php?page=groups"]' ) ).not.toBeNull();
	} );
} );

describe( 'accessibility', () => {
	it( 'the list and the editor of every kind have no unlabeled controls', async () => {
		api.list.mockResolvedValue( [
			{ id: 4, identifier: 'book', title: 'Books', active: true, source: 'db' },
			{ id: 0, identifier: 'movie', title: 'Movies', active: true, source: 'local' },
		] );
		await mount( 'post-types' );
		expect( accessibilityProblems( container ) ).toEqual( [] );
		for ( const kind of Object.keys( ALL ) ) {
			await act( async () => root.unmount() );
			container.remove();
			await mount( kind, '/wp-admin/admin.php?page=x&id=new' );
			expect( { kind, problems: accessibilityProblems( container ) } ).toEqual( { kind, problems: [] } );
		}
	} );
} );
