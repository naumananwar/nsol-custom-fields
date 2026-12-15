import fs from 'fs';
import path from 'path';

jest.mock( '@wordpress/api-fetch' );

import '../../fields';

const fixture = ( name ) => fs.readFileSync( path.join( __dirname, '../../../../../tests/fixtures', name ), 'utf8' );
const $ = ( s, root = document ) => root.querySelector( s );
const $$ = ( s, root = document ) => Array.from( root.querySelectorAll( s ) );
const click = ( el ) => el.dispatchEvent( new MouseEvent( 'click', { bubbles: true } ) );

afterEach( () => {
	document.body.innerHTML = '';
	delete window.wp;
	delete window.tinyMCE;
} );

/* ------------------------------------------------------------------ gallery */

describe( 'gallery', () => {
	const item = ( id ) =>
		`<li data-id="${ id }" draggable="true"><img src="t${ id }.jpg" alt=""><input type="hidden" name="nsol_cf[field_g][]" value="${ id }"><button type="button" class="nsol-gallery__remove" aria-label="Remove image">&times;</button></li>`;
	const markup = ( { ids = [], max = 0, min = 0, insert = 'append' } = {} ) =>
		`<form id="f"><div class="nsol-gallery" data-min="${ min }" data-max="${ max }" data-insert="${ insert }" data-preview-size="thumbnail" data-name="nsol_cf[field_g]" data-title="Photos">
			<input type="hidden" class="nsol-gallery__marker" name="nsol_cf[field_g][]" value="">
			<ul class="nsol-gallery__list">${ ids.map( item ).join( '' ) }</ul>
			<p class="nsol-gallery__footer"><button type="button" class="button nsol-gallery__add">Add images</button> <span class="nsol-gallery__count"></span></p></div></form>`;

	const att = ( id ) => ( { id, url: `full${ id }.jpg`, alt: `alt ${ id }`, sizes: { thumbnail: { url: `thumb${ id }.jpg` } } } );
	const mockMedia = ( attachments ) => {
		const handlers = {};
		const frame = {
			on: ( ev, fn ) => {
				handlers[ ev ] = fn;
			},
			open: jest.fn( () => handlers.select() ),
			state: () => ( { get: () => ( { toJSON: () => attachments } ) } ),
		};
		window.wp = { media: jest.fn( () => frame ) };
		return frame;
	};
	const submitted = () => Array.from( new FormData( $( '#f' ) ).getAll( 'nsol_cf[field_g][]' ) );
	const ids = () => $$( '.nsol-gallery__list > li' ).map( ( li ) => li.dataset.id );

	const mount = ( opts ) => {
		document.body.innerHTML = markup( opts );
		window.nsolCfInit( document );
	};

	it( 'reports the selection and always submits an empty marker so clearing is saved', () => {
		mount( { ids: [ 4, 7 ] } );
		expect( $( '.nsol-gallery__count' ).textContent ).toBe( '2 selected' );
		expect( submitted() ).toEqual( [ '', '4', '7' ] );
	} );

	it( 'adds the images chosen in the media modal and ignores duplicates', () => {
		mockMedia( [ att( 4 ), att( 9 ), att( 10 ) ] );
		mount( { ids: [ 4 ] } );
		click( $( '.nsol-gallery__add' ) );
		expect( ids() ).toEqual( [ '4', '9', '10' ] );
		expect( $( '.nsol-gallery__list li:nth-child(2) img' ).getAttribute( 'src' ) ).toBe( 'thumb9.jpg' );
		expect( submitted() ).toEqual( [ '', '4', '9', '10' ] );
		expect( window.wp.media.mock.calls[ 0 ][ 0 ] ).toMatchObject( { multiple: 'add', library: { type: 'image' } } );
	} );

	it( 'stops at the maximum', () => {
		mockMedia( [ att( 1 ), att( 2 ), att( 3 ) ] );
		mount( { max: 2 } );
		click( $( '.nsol-gallery__add' ) );
		expect( ids() ).toEqual( [ '1', '2' ] );
		expect( $( '.nsol-gallery__add' ).disabled ).toBe( true );
		expect( $( '.nsol-gallery__count' ).textContent ).toContain( 'maximum 2' );
	} );

	it( 'shows the minimum while it is not met', () => {
		mount( { min: 3, ids: [ 1 ] } );
		expect( $( '.nsol-gallery__count' ).textContent ).toContain( 'minimum 3' );
	} );

	it( 'can add new images to the beginning, keeping their order', () => {
		mockMedia( [ att( 8 ), att( 9 ) ] );
		mount( { ids: [ 1 ], insert: 'prepend' } );
		click( $( '.nsol-gallery__add' ) );
		expect( ids() ).toEqual( [ '8', '9', '1' ] );
	} );

	it( 'removes an image', () => {
		mount( { ids: [ 4, 7 ] } );
		click( $( '.nsol-gallery__list li[data-id="4"] .nsol-gallery__remove' ) );
		expect( ids() ).toEqual( [ '7' ] );
		expect( submitted() ).toEqual( [ '', '7' ] );
		expect( $( '.nsol-gallery__add' ).disabled ).toBe( false );
	} );

	it( 'reorders by drag and drop and submits the new order', () => {
		mount( { ids: [ 1, 2, 3 ] } );
		const [ a, , c ] = $$( '.nsol-gallery__list li' );
		const dt = { effectAllowed: '', setData: jest.fn() };
		const fire = ( target, name, extra = {} ) => {
			const e = new Event( name, { bubbles: true, cancelable: true } );
			Object.assign( e, { dataTransfer: dt }, extra );
			target.dispatchEvent( e );
		};
		fire( a, 'dragstart' );
		fire( c, 'dragover', { clientX: 10, clientY: 10 } );
		fire( c, 'dragend' );
		expect( ids() ).toEqual( [ '2', '3', '1' ] );
		expect( submitted() ).toEqual( [ '', '2', '3', '1' ] );
	} );

	it( 'does not throw when the media library is unavailable', () => {
		mount();
		expect( () => click( $( '.nsol-gallery__add' ) ) ).not.toThrow();
	} );

	it( 'copies its state into a duplicated row', () => {
		mount( { ids: [ 5, 6 ] } );
		const box = $( '.nsol-gallery' );
		const target = document.createElement( 'div' );
		target.innerHTML = markup( {} ).replace( '<form id="f">', '' ).replace( '</form>', '' );
		document.body.appendChild( target );
		window.nsolCfInit( document );
		const other = $$( '.nsol-gallery' )[ 1 ];
		other._nsolWidget.setState( box._nsolWidget.getState() );
		expect( $$( '.nsol-gallery__list li', other ).map( ( li ) => li.dataset.id ) ).toEqual( [ '5', '6' ] );
		expect( $( 'li img', other ).getAttribute( 'src' ) ).toBe( 't5.jpg' );
	} );
} );

/* ------------------------------------------------------------------ editors in rows */

describe( 'editors inside rows', () => {
	const calls = [];
	const mockEditor = () => {
		calls.length = 0;
		window.wp = {
			editor: {
				initialize: jest.fn( ( id, settings ) => calls.push( [ 'init', id, settings ] ) ),
				remove: jest.fn( ( id ) => calls.push( [ 'remove', id ] ) ),
			},
		};
		const content = {};
		window.tinyMCE = {
			triggerSave: jest.fn( () => calls.push( [ 'save' ] ) ),
			get: jest.fn( ( id ) => ( { setContent: ( v ) => ( content[ id ] = v ) } ) ),
			content,
		};
	};
	const row = () => $( '.nsol-rows__row' );
	const area = ( r = row() ) => $( 'textarea.nsol-wysiwyg', r );
	const mount = () => {
		document.body.innerHTML = `<form id="f">${ fixture( 'markup-editor.html' ) }</form>`;
		window.nsolCfInit( document );
	};

	it( 'renders a plain textarea in a row (never an inline editor) and the template one is not initialised', () => {
		mockEditor();
		mount();
		expect( area() ).not.toBeNull();
		expect( area().dataset.toolbar ).toBe( 'basic' );
		expect( area().value ).toBe( '<p>Hello</p>' );
		// Only the visible row's textarea was initialised; the template's is inert.
		expect( window.wp.editor.initialize ).toHaveBeenCalledTimes( 1 );
		expect( calls[ 0 ][ 1 ] ).toBe( area().id );
		expect( calls[ 0 ][ 2 ].tinymce.toolbar1 ).toContain( 'bold' );
		expect( calls[ 0 ][ 2 ].quicktags ).toBe( true );
	} );

	it( 'initialises the editor of a newly added row', () => {
		mockEditor();
		mount();
		click( $( ':scope > .nsol-rows__footer .nsol-rows__add', $( '.nsol-repeater' ) ) );
		expect( window.wp.editor.initialize ).toHaveBeenCalledTimes( 2 );
		const fresh = $$( '.nsol-rows__row' )[ 1 ];
		expect( calls[ 1 ][ 1 ] ).toBe( area( fresh ).id );
		expect( area( fresh ).id ).not.toBe( area( row() ).id );
	} );

	it( 'tears editors down before a row moves and recreates them after', () => {
		mockEditor();
		mount();
		click( $( ':scope > .nsol-rows__footer .nsol-rows__add', $( '.nsol-repeater' ) ) );
		calls.length = 0;
		click( $( '.nsol-rows__down', row() ) );
		const kinds = calls.map( ( c ) => c[ 0 ] );
		expect( kinds ).toEqual( [ 'save', 'remove', 'init' ] );
		expect( calls[ 1 ][ 1 ] ).toBe( calls[ 2 ][ 1 ] );
	} );

	it( 'removes the editor when its row is deleted', () => {
		mockEditor();
		mount();
		click( $( ':scope > .nsol-rows__footer .nsol-rows__add', $( '.nsol-repeater' ) ) );
		calls.length = 0;
		click( $( '.nsol-rows__remove', row() ) );
		expect( calls.map( ( c ) => c[ 0 ] ) ).toContain( 'remove' );
		expect( $$( '.nsol-rows__row' ) ).toHaveLength( 1 );
	} );

	it( 'a duplicate receives the text and its editor is told about it', () => {
		mockEditor();
		mount();
		click( $( '.nsol-rows__duplicate', row() ) );
		const copy = $$( '.nsol-rows__row' )[ 1 ];
		expect( area( copy ).value ).toBe( '<p>Hello</p>' );
		expect( window.tinyMCE.content[ area( copy ).id ] ).toBe( '<p>Hello</p>' );
	} );

	it( 'does nothing (and does not throw) when the editor scripts are not loaded', () => {
		delete window.wp;
		mount();
		expect( () => click( $( ':scope > .nsol-rows__footer .nsol-rows__add', $( '.nsol-repeater' ) ) ) ).not.toThrow();
		expect( $$( '.nsol-rows__row' ) ).toHaveLength( 2 );
	} );
} );
