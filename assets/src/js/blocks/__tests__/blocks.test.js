import { createRoot, useState } from '@wordpress/element';
import { act } from 'react';
import { blocksApi } from '../api';
import { registerBlocks } from '../../blocks';
import { makeEdit, makeSave } from '../Edit';
import FieldsForm from '../FieldsForm';
import Preview from '../Preview';

jest.mock( '../api', () => ( { blocksApi: { form: jest.fn(), values: jest.fn(), render: jest.fn() } } ) );
jest.mock( '@wordpress/blocks', () => ( { registerBlockType: jest.fn() } ) );
jest.mock( '@wordpress/data', () => ( { useSelect: () => 77 } ) );
jest.mock( '@wordpress/block-editor', () => {
	const InnerBlocks = ( { allowedBlocks } ) => <div data-testid="inner" data-allowed={ JSON.stringify( allowedBlocks ?? null ) } />;
	InnerBlocks.Content = () => <div data-testid="inner-content" />;
	return {
		InspectorControls: ( { children } ) => <aside data-testid="inspector">{ children }</aside>,
		BlockControls: ( { children } ) => <div data-testid="toolbar">{ children }</div>,
		useBlockProps: ( props ) => ( { ...props, 'data-block': 'yes' } ),
		InnerBlocks,
	};
} );
jest.mock( '@wordpress/components', () => ( {
	PanelBody: ( { title, children } ) => <section aria-label={ title }>{ children }</section>,
	ToolbarGroup: ( { children } ) => <div>{ children }</div>,
	ToolbarButton: ( { label, onClick } ) => <button type="button" aria-label={ label } onClick={ onClick } />,
} ) );

globalThis.IS_REACT_ACT_ENVIRONMENT = true;

let container;
let root;
const $ = ( s ) => container.querySelector( s );
const $$ = ( s ) => Array.from( container.querySelectorAll( s ) );
const render = async ( element ) => {
	container = document.createElement( 'div' );
	document.body.appendChild( container );
	root = createRoot( container );
	await act( async () => root.render( element ) );
};
const tick = ( ms = 0 ) => act( async () => { jest.advanceTimersByTime( ms ); await Promise.resolve(); await Promise.resolve(); } );

const FORM_HTML = '<div class="nsol-cf-fields"><div class="nsol-cf-field" data-key="field_t" data-type="text"><input type="text" name="nsol_cf[field_t]" value="Hello"></div></div>';

beforeEach( () => {
	jest.useFakeTimers();
	jest.clearAllMocks();
	window.nsolCfInit = jest.fn();
	window.nsolCfDestroy = jest.fn();
} );

afterEach( async () => {
	if ( root ) {
		await act( async () => root.unmount() );
		container.remove();
		root = undefined;
	}
	jest.useRealTimers();
	delete window.nsolCfInit;
	delete window.nsolCfDestroy;
} );

/* ------------------------------------------------------------------ registration */

describe( 'registerBlocks', () => {
	it( 'attaches edit and save to every block the server defined', () => {
		const register = jest.fn();
		registerBlocks( { blocks: [ { name: 'nsol/hero', title: 'Hero', mode: 'preview', jsx: false }, { name: 'acme/card', title: 'Card', mode: 'edit', jsx: true } ] }, register );
		expect( register ).toHaveBeenCalledTimes( 2 );
		expect( register.mock.calls[ 0 ][ 0 ] ).toBe( 'nsol/hero' );
		expect( typeof register.mock.calls[ 0 ][ 1 ].edit ).toBe( 'function' );
		expect( typeof register.mock.calls[ 1 ][ 1 ].save ).toBe( 'function' );
	} );

	it( 'does nothing without configuration', () => {
		const register = jest.fn();
		registerBlocks( undefined, register );
		registerBlocks( {}, register );
		expect( register ).not.toHaveBeenCalled();
	} );

	it( 'saves nothing for plain blocks and the inner blocks for blocks that allow them', async () => {
		const Plain = makeSave( { jsx: false } );
		const Inner = makeSave( { jsx: true } );
		expect( Plain() ).toBeNull();
		await render( <Inner /> );
		expect( $( '[data-testid="inner-content"]' ) ).not.toBeNull();
	} );
} );

/* ------------------------------------------------------------------ fields form */

describe( 'FieldsForm', () => {
	it( 'loads the form from the server, initialises its widgets and reports clean data after edits', async () => {
		blocksApi.form.mockResolvedValue( { html: FORM_HTML } );
		blocksApi.values.mockResolvedValue( { data: { title: 'Clean', _title: 'field_t' }, errors: {} } );
		const onData = jest.fn();
		await render( <FieldsForm name="nsol/hero" data={ { title: 'Old' } } postId={ 77 } onData={ onData } /> );
		await tick();

		expect( blocksApi.form ).toHaveBeenCalledWith( 'nsol/hero', { title: 'Old' }, 77 );
		expect( $( 'form input[name="nsol_cf[field_t]"]' ).value ).toBe( 'Hello' );
		expect( window.nsolCfInit ).toHaveBeenCalledWith( $( 'form.nsol-block-form' ) );

		const input = $( 'input' );
		input.value = 'Hello world';
		input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		await tick( 400 );
		expect( blocksApi.values ).not.toHaveBeenCalled(); // debounced
		await tick( 200 );
		expect( blocksApi.values ).toHaveBeenCalledTimes( 1 );
		const [ name, form, data, postId ] = blocksApi.values.mock.calls[ 0 ];
		expect( name ).toBe( 'nsol/hero' );
		expect( new URLSearchParams( form ).get( 'nsol_cf[field_t]' ) ).toBe( 'Hello world' );
		expect( data ).toEqual( { title: 'Old' } );
		expect( postId ).toBe( 77 );
		expect( onData ).toHaveBeenCalledWith( { title: 'Clean', _title: 'field_t' } );
	} );

	it( 'does not reload the form for data it produced itself, but does when the data changes from outside', async () => {
		blocksApi.form.mockResolvedValue( { html: FORM_HTML } );
		blocksApi.values.mockResolvedValue( { data: { title: 'Clean' }, errors: {} } );
		let setData;
		const Host = () => {
			const [ data, set ] = useState( { title: 'Old' } );
			setData = set;
			return <FieldsForm name="nsol/hero" data={ data } postId={ 1 } onData={ set } />;
		};
		await render( <Host /> );
		await tick();
		expect( blocksApi.form ).toHaveBeenCalledTimes( 1 );

		$( 'input' ).dispatchEvent( new Event( 'input', { bubbles: true } ) );
		await tick( 600 );
		await tick();
		expect( blocksApi.values ).toHaveBeenCalledTimes( 1 );
		expect( blocksApi.form ).toHaveBeenCalledTimes( 1 ); // our own change does not reload the form

		await act( async () => setData( { title: 'Undone' } ) ); // e.g. the user pressed undo
		await tick();
		expect( blocksApi.form ).toHaveBeenCalledTimes( 2 );
		expect( blocksApi.form.mock.calls[ 1 ][ 1 ] ).toEqual( { title: 'Undone' } );
	} );

	it( 'shows what the server did not accept', async () => {
		blocksApi.form.mockResolvedValue( { html: FORM_HTML } );
		blocksApi.values.mockResolvedValue( { data: {}, errors: { field_t: 'Title is required.\nToo short.' } } );
		await render( <FieldsForm name="nsol/hero" data={ {} } postId={ 0 } onData={ jest.fn() } /> );
		await tick();
		$( 'input' ).dispatchEvent( new Event( 'change', { bubbles: true } ) );
		await tick( 600 );
		await tick();
		expect( container.textContent ).toContain( 'Title is required.' );
		expect( container.textContent ).toContain( 'Too short.' );
		expect( $$( '.notice-warning li' ) ).toHaveLength( 2 );
	} );

	it( 'ignores a response that was superseded by a newer edit', async () => {
		blocksApi.form.mockResolvedValue( { html: FORM_HTML } );
		let resolveFirst;
		blocksApi.values
			.mockImplementationOnce( () => new Promise( ( r ) => ( resolveFirst = r ) ) )
			.mockResolvedValueOnce( { data: { v: 'second' }, errors: {} } );
		const onData = jest.fn();
		await render( <FieldsForm name="nsol/hero" data={ {} } postId={ 0 } onData={ onData } /> );
		await tick();
		$( 'input' ).dispatchEvent( new Event( 'input', { bubbles: true } ) );
		await tick( 600 );
		$( 'input' ).dispatchEvent( new Event( 'input', { bubbles: true } ) );
		await tick( 600 );
		await tick();
		await act( async () => resolveFirst( { data: { v: 'first' }, errors: {} } ) );
		expect( onData ).toHaveBeenCalledTimes( 1 );
		expect( onData ).toHaveBeenCalledWith( { v: 'second' } );
	} );

	it( 'reacts to the widgets own change events and tears them down on unmount', async () => {
		blocksApi.form.mockResolvedValue( { html: FORM_HTML } );
		blocksApi.values.mockResolvedValue( { data: {}, errors: {} } );
		await render( <FieldsForm name="nsol/hero" data={ {} } postId={ 0 } onData={ jest.fn() } /> );
		await tick();
		$( 'form' ).dispatchEvent( new CustomEvent( 'nsol:change', { bubbles: true } ) );
		await tick( 600 );
		expect( blocksApi.values ).toHaveBeenCalledTimes( 1 );
		const form = $( 'form' );
		await act( async () => root.unmount() );
		root = undefined;
		expect( window.nsolCfDestroy ).toHaveBeenCalledWith( form );
		container.remove();
	} );

	it( 'never submits the form', async () => {
		blocksApi.form.mockResolvedValue( { html: FORM_HTML } );
		await render( <FieldsForm name="nsol/hero" data={ {} } postId={ 0 } onData={ jest.fn() } /> );
		await tick();
		const submit = new Event( 'submit', { bubbles: true, cancelable: true } );
		$( 'form' ).dispatchEvent( submit );
		expect( submit.defaultPrevented ).toBe( true );
	} );

	it( 'explains an empty form and reports load and save failures', async () => {
		blocksApi.form.mockResolvedValueOnce( { html: '' } );
		await render( <FieldsForm name="nsol/hero" data={ {} } postId={ 0 } onData={ jest.fn() } /> );
		await tick();
		expect( container.textContent ).toContain( 'No field group is assigned' );
		await act( async () => root.unmount() );
		container.remove();
		root = undefined;

		blocksApi.form.mockRejectedValueOnce( new Error( 'Forbidden' ) );
		await render( <FieldsForm name="nsol/hero" data={ {} } postId={ 0 } onData={ jest.fn() } /> );
		await tick();
		expect( $( '.notice-error' ).textContent ).toContain( 'Forbidden' );
		await act( async () => root.unmount() );
		container.remove();
		root = undefined;

		blocksApi.form.mockResolvedValueOnce( { html: FORM_HTML } );
		blocksApi.values.mockRejectedValueOnce( new Error( 'Too large' ) );
		await render( <FieldsForm name="nsol/hero" data={ {} } postId={ 0 } onData={ jest.fn() } /> );
		await tick();
		$( 'input' ).dispatchEvent( new Event( 'input', { bubbles: true } ) );
		await tick( 600 );
		await tick();
		expect( $( '[role="alert"]' ).textContent ).toContain( 'Too large' );
	} );
} );

/* ------------------------------------------------------------------ preview */

describe( 'Preview', () => {
	it( 'renders the server output after a short delay and re-renders when the attributes change', async () => {
		blocksApi.render.mockResolvedValue( { html: '<p class="hero">Hi <a href="/x">link</a></p>' } );
		await render( <Preview name="nsol/hero" attributes={ { data: { a: 1 } } } postId={ 5 } /> );
		expect( container.textContent ).toContain( 'Loading preview' );
		await tick( 400 );
		expect( blocksApi.render ).toHaveBeenCalledWith( 'nsol/hero', { data: { a: 1 } }, 5 );
		expect( $( '.hero' ).textContent ).toContain( 'Hi' );

		blocksApi.render.mockResolvedValue( { html: '<p class="hero">Changed</p>' } );
		await act( async () => root.render( <Preview name="nsol/hero" attributes={ { data: { a: 2 } } } postId={ 5 } /> ) );
		await tick( 400 );
		expect( blocksApi.render ).toHaveBeenCalledTimes( 2 );
		expect( $( '.hero' ).textContent ).toBe( 'Changed' );
	} );

	it( 'only renders once for a burst of changes (debounce)', async () => {
		blocksApi.render.mockResolvedValue( { html: '<p>x</p>' } );
		await render( <Preview name="nsol/hero" attributes={ { data: { a: 1 } } } postId={ 0 } /> );
		await act( async () => root.render( <Preview name="nsol/hero" attributes={ { data: { a: 2 } } } postId={ 0 } /> ) );
		await act( async () => root.render( <Preview name="nsol/hero" attributes={ { data: { a: 3 } } } postId={ 0 } /> ) );
		await tick( 400 );
		expect( blocksApi.render ).toHaveBeenCalledTimes( 1 );
		expect( blocksApi.render.mock.calls[ 0 ][ 1 ] ).toEqual( { data: { a: 3 } } );
	} );

	it( 'does not follow links inside the preview', async () => {
		blocksApi.render.mockResolvedValue( { html: '<a id="l" href="https://example.com">go</a>' } );
		await render( <Preview name="nsol/hero" attributes={ {} } postId={ 0 } /> );
		await tick( 400 );
		const click = new MouseEvent( 'click', { bubbles: true, cancelable: true } );
		$( '#l' ).dispatchEvent( click );
		expect( click.defaultPrevented ).toBe( true );
	} );

	it( 'explains empty output and shows errors', async () => {
		blocksApi.render.mockResolvedValueOnce( { html: '  ' } );
		await render( <Preview name="nsol/hero" attributes={ {} } postId={ 0 } /> );
		await tick( 400 );
		expect( container.textContent ).toContain( 'no output yet' );
		blocksApi.render.mockRejectedValueOnce( new Error( 'Boom' ) );
		await act( async () => root.render( <Preview name="nsol/hero" attributes={ { x: 1 } } postId={ 0 } /> ) );
		await tick( 400 );
		expect( $( '[role="alert"]' ).textContent ).toContain( 'Boom' );
	} );
} );

/* ------------------------------------------------------------------ edit */

describe( 'Edit', () => {
	const def = ( over = {} ) => ( { name: 'nsol/hero', title: 'Hero', mode: 'preview', jsx: false, allowedBlocks: null, ...over } );
	const mountEdit = async ( d, attributes = {}, isSelected = false ) => {
		blocksApi.form.mockResolvedValue( { html: FORM_HTML } );
		blocksApi.render.mockResolvedValue( { html: '<p class="out">preview</p>' } );
		const setAttributes = jest.fn();
		const Edit = makeEdit( d );
		await render( <Edit attributes={ { data: {}, ...attributes } } setAttributes={ setAttributes } isSelected={ isSelected } /> );
		await tick( 400 );
		return setAttributes;
	};

	it( 'preview mode: shows the server preview in the block and the fields in the sidebar', async () => {
		await mountEdit( def() );
		expect( $( '[data-block="yes"] .out' ) ).not.toBeNull();
		expect( $( '[data-block="yes"] form' ) ).toBeNull();
		expect( $( '[data-testid="inspector"] form' ) ).not.toBeNull();
		expect( blocksApi.form ).toHaveBeenCalledWith( 'nsol/hero', {}, 77 );
	} );

	it( 'edit mode: shows the fields in the block', async () => {
		await mountEdit( def(), { mode: 'edit' } );
		expect( $( '[data-block="yes"] form' ) ).not.toBeNull();
		expect( $( '[data-block="yes"] .out' ) ).toBeNull();
		expect( $( '[data-testid="inspector"] form' ) ).toBeNull();
	} );

	it( 'the block attribute wins over the definition default, and auto follows the selection', async () => {
		await mountEdit( def( { mode: 'edit' } ), { mode: 'preview' } );
		expect( $( '[data-block="yes"] .out' ) ).not.toBeNull();
		await act( async () => root.unmount() );
		container.remove();
		root = undefined;

		await mountEdit( def( { mode: 'auto' } ), {}, true );
		expect( $( '[data-block="yes"] form' ) ).not.toBeNull();
		await act( async () => root.unmount() );
		container.remove();
		root = undefined;

		await mountEdit( def( { mode: 'auto' } ), {}, false );
		expect( $( '[data-block="yes"] .out' ) ).not.toBeNull();
	} );

	it( 'the toolbar button switches between editing and previewing', async () => {
		const setAttributes = await mountEdit( def() );
		await act( async () => $( '[data-testid="toolbar"] button' ).dispatchEvent( new MouseEvent( 'click', { bubbles: true } ) ) );
		expect( setAttributes ).toHaveBeenCalledWith( { mode: 'edit' } );

		await act( async () => root.unmount() );
		container.remove();
		root = undefined;
		const again = await mountEdit( def(), { mode: 'edit' } );
		expect( $( '[data-testid="toolbar"] button' ).getAttribute( 'aria-label' ) ).toBe( 'Show preview' );
		await act( async () => $( '[data-testid="toolbar"] button' ).dispatchEvent( new MouseEvent( 'click', { bubbles: true } ) ) );
		expect( again ).toHaveBeenCalledWith( { mode: 'preview' } );
	} );

	it( 'stores the clean data the form returns in the block attributes', async () => {
		blocksApi.values.mockResolvedValue( { data: { t: 'x' }, errors: {} } );
		const setAttributes = await mountEdit( def(), { mode: 'edit' } );
		$( 'input' ).dispatchEvent( new Event( 'input', { bubbles: true } ) );
		await tick( 600 );
		await tick();
		expect( setAttributes ).toHaveBeenCalledWith( { data: { t: 'x' } } );
	} );

	it( 'blocks that allow inner blocks render them, restricted to the allowed list', async () => {
		await mountEdit( def( { jsx: true, allowedBlocks: [ 'core/paragraph' ] } ) );
		expect( JSON.parse( $( '[data-testid="inner"]' ).dataset.allowed ) ).toEqual( [ 'core/paragraph' ] );
		await act( async () => root.unmount() );
		container.remove();
		root = undefined;
		await mountEdit( def() );
		expect( $( '[data-testid="inner"]' ) ).toBeNull();
	} );
} );
