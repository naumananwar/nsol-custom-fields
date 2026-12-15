import apiFetch from '@wordpress/api-fetch';
import { initTabs } from '../tabs';
import { initAccordions } from '../accordion';
import { initPickers } from '../picker';
import { initMedia } from '../media';
import { initOembed } from '../oembed';
import { initRange } from '../simple';
import { initConditions } from '../conditional';

jest.mock( '@wordpress/api-fetch' );

const wait = ( ms = 20 ) => new Promise( ( r ) => setTimeout( r, ms ) );
const $ = ( s ) => document.querySelector( s );
const $$ = ( s ) => Array.from( document.querySelectorAll( s ) );
const click = ( el ) => el.dispatchEvent( new MouseEvent( 'click', { bubbles: true } ) );

afterEach( () => {
	document.body.innerHTML = '';
	jest.clearAllMocks();
} );

/* ------------------------------------------------------------------ tabs */

describe( 'tabs', () => {
	const markup = ( extra = '' ) =>
		`<div class="nsol-cf-fields">
			<div class="nsol-cf-field" data-key="field_before" data-type="text"><div class="nsol-cf-input"><input></div></div>
			<div class="nsol-cf-field" data-key="field_t1" data-type="tab" data-label="One" data-placement="top" data-endpoint="0" ${ extra }><span class="nsol-cf-tab-marker">One</span></div>
			<div class="nsol-cf-field" data-key="field_f1" data-type="text"><div class="nsol-cf-input"><input></div></div>
			<div class="nsol-cf-field" data-key="field_t2" data-type="tab" data-label="Two" data-placement="top" data-endpoint="0"></div>
			<div class="nsol-cf-field" data-key="field_f2" data-type="text"><div class="nsol-cf-input"><input></div></div>
		</div>`;

	it( 'builds an accessible tab bar and shows only the active panel', () => {
		document.body.innerHTML = markup();
		initTabs( document );
		const buttons = $$( '.nsol-cf-tabs [role="tab"]' );
		expect( buttons.map( ( b ) => b.textContent ) ).toEqual( [ 'One', 'Two' ] );
		expect( buttons[ 0 ].getAttribute( 'aria-selected' ) ).toBe( 'true' );
		expect( $( '[data-key="field_f1"]' ).classList.contains( 'nsol-cf-tab-inactive' ) ).toBe( false );
		expect( $( '[data-key="field_f2"]' ).classList.contains( 'nsol-cf-tab-inactive' ) ).toBe( true );
		expect( $( '[data-key="field_before"]' ).classList.contains( 'nsol-cf-tab-inactive' ) ).toBe( false );
	} );

	it( 'switches tabs by click and by arrow keys', () => {
		document.body.innerHTML = markup();
		initTabs( document );
		const [ one, two ] = $$( '.nsol-cf-tabs [role="tab"]' );
		click( two );
		expect( two.getAttribute( 'aria-selected' ) ).toBe( 'true' );
		expect( $( '[data-key="field_f1"]' ).classList.contains( 'nsol-cf-tab-inactive' ) ).toBe( true );
		expect( $( '[data-key="field_f2"]' ).classList.contains( 'nsol-cf-tab-inactive' ) ).toBe( false );

		two.dispatchEvent( new KeyboardEvent( 'keydown', { key: 'ArrowRight', bubbles: true } ) );
		expect( one.getAttribute( 'aria-selected' ) ).toBe( 'true' ); // wraps around
		one.dispatchEvent( new KeyboardEvent( 'keydown', { key: 'ArrowLeft', bubbles: true } ) );
		expect( two.getAttribute( 'aria-selected' ) ).toBe( 'true' );
	} );

	it( 'an endpoint tab starts a separate tab group', () => {
		document.body.innerHTML = markup().replace( 'data-key="field_t2" data-type="tab" data-label="Two" data-placement="top" data-endpoint="0"', 'data-key="field_t2" data-type="tab" data-label="Two" data-placement="top" data-endpoint="1"' );
		initTabs( document );
		expect( $$( '.nsol-cf-tabs' ) ).toHaveLength( 2 );
	} );

	it( 'hides a tab hidden by conditional logic and moves to the first visible tab', async () => {
		document.body.innerHTML = markup().replace( 'data-endpoint="0" ', 'data-endpoint="0" data-conditions=\'[[{"field":"field_before","operator":"==","value":"show"}]]\' ' );
		$( '[data-key="field_before"] input' ).value = 'hide';
		// Conditional logic runs first (as in fields.js), then tabs.
		initConditions( document );
		initTabs( document );
		await wait();
		const [ one, two ] = $$( '.nsol-cf-tabs [role="tab"]' );
		expect( one.parentElement.hidden ).toBe( true );
		expect( two.getAttribute( 'aria-selected' ) ).toBe( 'true' );

		$( '[data-key="field_before"] input' ).value = 'show';
		$( '[data-key="field_before"] input' ).dispatchEvent( new Event( 'input', { bubbles: true } ) );
		await wait();
		expect( one.parentElement.hidden ).toBe( false );
	} );

	it( 'left-aligned tabs make a vertical bar beside the fields of the active tab', () => {
		document.body.innerHTML = markup().replace( /data-placement="top"/g, 'data-placement="left"' );
		// jsdom has no layout: give the panels positions the way a browser would.
		Object.defineProperty( $( '[data-key="field_f1"]' ), 'offsetTop', { value: 40, configurable: true } );
		Object.defineProperty( $( '[data-key="field_f2"]' ), 'offsetTop', { value: 40, configurable: true } );
		initTabs( document );
		const container = $( '.nsol-cf-fields' );
		const bar = $( '.nsol-cf-tabs' );
		expect( container.classList.contains( 'nsol-cf-has-side-tabs' ) ).toBe( true );
		expect( bar.classList.contains( 'is-left' ) ).toBe( true );
		expect( bar.querySelector( '[role="tablist"]' ).getAttribute( 'aria-orientation' ) ).toBe( 'vertical' );
		expect( bar.style.top ).toBe( '40px' );

		// Up and down move between vertical tabs.
		const [ one, two ] = $$( '.nsol-cf-tabs [role="tab"]' );
		one.dispatchEvent( new KeyboardEvent( 'keydown', { key: 'ArrowDown', bubbles: true } ) );
		expect( two.getAttribute( 'aria-selected' ) ).toBe( 'true' );
		expect( $( '[data-key="field_f2"]' ).classList.contains( 'nsol-cf-tab-inactive' ) ).toBe( false );
	} );

	it( 'top-aligned tabs stay horizontal and leave the layout alone', () => {
		document.body.innerHTML = markup();
		initTabs( document );
		expect( $( '.nsol-cf-fields' ).classList.contains( 'nsol-cf-has-side-tabs' ) ).toBe( false );
		expect( $( '.nsol-cf-tabs' ).classList.contains( 'is-top' ) ).toBe( true );
		expect( $( '[role="tablist"]' ).getAttribute( 'aria-orientation' ) ).toBe( 'horizontal' );
		expect( $( '.nsol-cf-tabs' ).style.top ).toBe( '' );
	} );

	it( 'does nothing without tab fields', () => {
		document.body.innerHTML = '<div class="nsol-cf-fields"><div class="nsol-cf-field" data-key="field_a" data-type="text"></div></div>';
		initTabs( document );
		expect( $( '.nsol-cf-tabs' ) ).toBeNull();
	} );
} );

/* ------------------------------------------------------------------ accordion */

describe( 'accordion', () => {
	const acc = ( key, label, attrs = '' ) =>
		`<div class="nsol-cf-field" data-key="${ key }" data-type="accordion" data-label="${ label }" data-open="0" data-multi-expand="0" data-endpoint="0" ${ attrs }><div class="nsol-cf-input"><span class="nsol-cf-accordion-marker">${ label }</span></div></div>`;
	const text = ( key ) => `<div class="nsol-cf-field" data-key="${ key }" data-type="text"><div class="nsol-cf-input"><input></div></div>`;

	it( 'toggles a panel and keeps aria-expanded in sync', () => {
		document.body.innerHTML = `<div class="nsol-cf-fields">${ acc( 'field_a1', 'A' ) }${ text( 'field_x' ) }</div>`;
		initAccordions( document );
		const btn = $( '.nsol-cf-accordion__toggle' );
		expect( btn.getAttribute( 'aria-expanded' ) ).toBe( 'false' );
		expect( $( '[data-key="field_x"]' ).classList.contains( 'nsol-cf-accordion-closed' ) ).toBe( true );
		click( btn );
		expect( btn.getAttribute( 'aria-expanded' ) ).toBe( 'true' );
		expect( $( '[data-key="field_x"]' ).classList.contains( 'nsol-cf-accordion-closed' ) ).toBe( false );
		click( btn );
		expect( $( '[data-key="field_x"]' ).classList.contains( 'nsol-cf-accordion-closed' ) ).toBe( true );
	} );

	it( 'opens by default when configured and closes others unless multi expand', () => {
		document.body.innerHTML = `<div class="nsol-cf-fields">${ acc( 'field_a1', 'A', '' ).replace( 'data-open="0"', 'data-open="1"' ) }${ text( 'field_x' ) }${ acc( 'field_a2', 'B' ) }${ text( 'field_y' ) }</div>`;
		initAccordions( document );
		const [ a, b ] = $$( '.nsol-cf-accordion__toggle' );
		expect( a.getAttribute( 'aria-expanded' ) ).toBe( 'true' );
		click( b );
		expect( a.getAttribute( 'aria-expanded' ) ).toBe( 'false' );
		expect( b.getAttribute( 'aria-expanded' ) ).toBe( 'true' );
	} );

	it( 'an endpoint accordion ends the section and renders nothing', () => {
		document.body.innerHTML = `<div class="nsol-cf-fields">${ acc( 'field_a1', 'A' ) }${ text( 'field_in' ) }${ acc( 'field_end', 'End' ).replace( 'data-endpoint="0"', 'data-endpoint="1"' ) }${ text( 'field_out' ) }</div>`;
		initAccordions( document );
		expect( $$( '.nsol-cf-accordion__toggle' ) ).toHaveLength( 1 );
		expect( $( '[data-key="field_in"]' ).classList.contains( 'nsol-cf-accordion-closed' ) ).toBe( true );
		expect( $( '[data-key="field_out"]' ).classList.contains( 'nsol-cf-accordion-closed' ) ).toBe( false );
		expect( $( '[data-key="field_end"]' ).classList.contains( 'nsol-cf-accordion-endpoint' ) ).toBe( true );
	} );
} );

/* ------------------------------------------------------------------ picker */

describe( 'picker (static choices)', () => {
	const markup = ( { multiple = true, max = 0, selected = '' } = {} ) =>
		`<form><div class="nsol-picker" id="p" data-multiple="${ multiple ? 1 : 0 }" data-source="static" data-name="nsol_cf[field_s]" data-max="${ max }" data-sortable="0"
			data-choices='${ JSON.stringify( [ { id: 'r', label: 'Red' }, { id: 'g', label: 'Green' }, { id: 'b', label: 'Blue' } ] ) }'>
			${ multiple ? '<input type="hidden" class="nsol-picker__marker" name="nsol_cf[field_s][]" value=""><ul class="nsol-picker__selected">' + selected + '</ul>' : '<input type="hidden" class="nsol-picker__value" name="nsol_cf[field_s]" value=""><div class="nsol-picker__current" hidden><span class="nsol-picker__label"></span> <button type="button" class="nsol-picker__remove">x</button></div>' }
			<input type="search" class="nsol-picker__search" placeholder="Search…"><ul class="nsol-picker__results" hidden></ul></div></form>`;

	const search = ( text ) => {
		const input = $( '.nsol-picker__search' );
		input.value = text;
		input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		return wait( 300 );
	};
	const options = () => $$( '.nsol-picker__results [role="option"]' ).map( ( o ) => o.textContent );

	it( 'filters choices as you type and adds the chosen one as a hidden input', async () => {
		document.body.innerHTML = markup();
		initPickers( document );
		await search( 'gr' );
		expect( options() ).toEqual( [ 'Green' ] );
		$( '.nsol-picker__results [role="option"]' ).dispatchEvent( new MouseEvent( 'mousedown', { bubbles: true } ) );
		const inputs = $$( '.nsol-picker__selected input' );
		expect( inputs ).toHaveLength( 1 );
		expect( inputs[ 0 ].name ).toBe( 'nsol_cf[field_s][]' );
		expect( inputs[ 0 ].value ).toBe( 'g' );
		expect( $( '.nsol-picker__results' ).hidden ).toBe( true );
	} );

	it( 'does not offer values that are already selected', async () => {
		document.body.innerHTML = markup( { selected: '<li data-id="r"><span class="nsol-picker__label">Red</span><input type="hidden" name="nsol_cf[field_s][]" value="r"><button type="button" class="nsol-picker__remove">x</button></li>' } );
		initPickers( document );
		await search( '' );
		expect( options() ).toEqual( [ 'Green', 'Blue' ] );
	} );

	it( 'removes a selected item', async () => {
		document.body.innerHTML = markup( { selected: '<li data-id="r"><span class="nsol-picker__label">Red</span><input type="hidden" name="nsol_cf[field_s][]" value="r"><button type="button" class="nsol-picker__remove">x</button></li>' } );
		initPickers( document );
		click( $( '.nsol-picker__remove' ) );
		expect( $$( '.nsol-picker__selected li' ) ).toHaveLength( 0 );
	} );

	it( 'enforces the maximum', async () => {
		document.body.innerHTML = markup( { max: 1 } );
		initPickers( document );
		await search( '' );
		$( '.nsol-picker__results [role="option"]' ).dispatchEvent( new MouseEvent( 'mousedown', { bubbles: true } ) );
		expect( $( '.nsol-picker__search' ).disabled ).toBe( true );
		expect( $$( '.nsol-picker__selected li' ) ).toHaveLength( 1 );
	} );

	it( 'single mode stores one value and can be cleared', async () => {
		document.body.innerHTML = markup( { multiple: false } );
		initPickers( document );
		await search( 'blue' );
		$( '.nsol-picker__results [role="option"]' ).dispatchEvent( new MouseEvent( 'mousedown', { bubbles: true } ) );
		expect( $( '.nsol-picker__value' ).value ).toBe( 'b' );
		expect( $( '.nsol-picker__current' ).hidden ).toBe( false );
		expect( $( '.nsol-picker__current .nsol-picker__label' ).textContent ).toBe( 'Blue' );
		click( $( '.nsol-picker__remove' ) );
		expect( $( '.nsol-picker__value' ).value ).toBe( '' );
		expect( $( '.nsol-picker__current' ).hidden ).toBe( true );
	} );

	it( 'keyboard: arrows move, Enter chooses and never submits the form', async () => {
		document.body.innerHTML = markup();
		initPickers( document );
		await search( '' );
		const input = $( '.nsol-picker__search' );
		input.dispatchEvent( new KeyboardEvent( 'keydown', { key: 'ArrowDown', bubbles: true } ) );
		input.dispatchEvent( new KeyboardEvent( 'keydown', { key: 'ArrowDown', bubbles: true } ) );
		expect( $$( '[role="option"]' )[ 1 ].classList.contains( 'is-active' ) ).toBe( true );
		const enter = new KeyboardEvent( 'keydown', { key: 'Enter', bubbles: true, cancelable: true } );
		input.dispatchEvent( enter );
		expect( enter.defaultPrevented ).toBe( true );
		expect( $$( '.nsol-picker__selected input' ).map( ( i ) => i.value ) ).toEqual( [ 'g' ] );
		input.dispatchEvent( new KeyboardEvent( 'keydown', { key: 'Escape', bubbles: true } ) );
		expect( $( '.nsol-picker__results' ).hidden ).toBe( true );
	} );

	it( 'is initialised only once per element', () => {
		document.body.innerHTML = markup();
		initPickers( document );
		initPickers( document );
		expect( $( '.nsol-picker' ).dataset.nsolInit ).toBe( '1' );
	} );

	it( 'escapes labels instead of rendering them as HTML', async () => {
		document.body.innerHTML = markup().replace( 'Red', '<img src=x onerror=alert(1)>' );
		initPickers( document );
		await search( '' );
		expect( $( '.nsol-picker__results img' ) ).toBeNull();
	} );
} );

describe( 'picker (REST search)', () => {
	const markup = `<div class="nsol-picker" id="r" data-multiple="1" data-source="rest" data-name="n" data-field="field_rel" data-max="0" data-sortable="1">
		<input type="hidden" class="nsol-picker__marker" name="n[]" value=""><ul class="nsol-picker__selected"></ul>
		<input type="search" class="nsol-picker__search"><ul class="nsol-picker__results" hidden></ul></div>`;

	it( 'asks the server with the field key and shows results, then loads more', async () => {
		apiFetch
			.mockResolvedValueOnce( { results: [ { id: 1, label: 'One', sub: 'Page' } ], more: true } )
			.mockResolvedValueOnce( { results: [ { id: 2, label: 'Two', sub: 'Post' } ], more: false } );
		document.body.innerHTML = markup;
		initPickers( document );
		$( '.nsol-picker__search' ).dispatchEvent( new Event( 'focus' ) );
		await wait();
		expect( apiFetch.mock.calls[ 0 ][ 0 ].path ).toContain( 'field=field_rel' );
		expect( apiFetch.mock.calls[ 0 ][ 0 ].path ).toContain( '/nsol/v1/relation/search' );
		expect( $$( '[role="option"]' ) ).toHaveLength( 1 );
		$( '.nsol-picker__more' ).dispatchEvent( new MouseEvent( 'mousedown', { bubbles: true } ) );
		await wait();
		expect( apiFetch.mock.calls[ 1 ][ 0 ].path ).toContain( 'page=2' );
		expect( $$( '[role="option"]' ) ).toHaveLength( 2 );
		expect( $( '.nsol-picker__more' ) ).toBeNull();
	} );

	it( 'shows the server error message', async () => {
		apiFetch.mockRejectedValueOnce( new Error( 'Sorry, nope' ) );
		document.body.innerHTML = markup;
		initPickers( document );
		$( '.nsol-picker__search' ).dispatchEvent( new Event( 'focus' ) );
		await wait();
		expect( $( '.nsol-picker__results' ).textContent ).toContain( 'Sorry, nope' );
	} );

	it( 'selected items become draggable when sortable', async () => {
		apiFetch.mockResolvedValueOnce( { results: [ { id: 7, label: 'Seven' } ], more: false } );
		document.body.innerHTML = markup;
		initPickers( document );
		$( '.nsol-picker__search' ).dispatchEvent( new Event( 'focus' ) );
		await wait();
		$( '[role="option"]' ).dispatchEvent( new MouseEvent( 'mousedown', { bubbles: true } ) );
		expect( $( '.nsol-picker__selected li' ).draggable ).toBe( true );
	} );
} );

/* ------------------------------------------------------------------ media */

describe( 'media', () => {
	const markup = ( id = '' ) =>
		`<div class="nsol-media" data-kind="image" data-preview-size="thumbnail" data-title="Photo" data-button="Use">
			<input type="hidden" id="i" name="x" value="${ id }"><div class="nsol-media__preview"></div>
			<p><button type="button" class="button nsol-media__add">Add image</button><button type="button" class="nsol-media__remove" ${ id ? '' : 'hidden' }>Remove</button></p></div>`;

	const mockMedia = ( attachment ) => {
		const handlers = {};
		const frame = {
			on: ( ev, fn ) => {
				handlers[ ev ] = fn;
			},
			open: jest.fn( () => handlers.select() ),
			state: () => ( { get: () => ( { first: () => ( { toJSON: () => attachment } ) } ) } ),
		};
		window.wp = { media: jest.fn( () => frame ) };
		return frame;
	};

	afterEach( () => {
		delete window.wp;
	} );

	it( 'stores the chosen attachment id and shows a preview', () => {
		mockMedia( { id: 55, type: 'image', url: 'full.jpg', alt: 'A cat', sizes: { thumbnail: { url: 'thumb.jpg' } } } );
		document.body.innerHTML = markup();
		initMedia( document );
		const changed = jest.fn();
		$( '#i' ).addEventListener( 'change', changed );
		click( $( '.nsol-media__add' ) );
		expect( $( '#i' ).value ).toBe( '55' );
		expect( $( '.nsol-media__preview img' ).getAttribute( 'src' ) ).toBe( 'thumb.jpg' );
		expect( $( '.nsol-media__preview img' ).alt ).toBe( 'A cat' );
		expect( $( '.nsol-media__remove' ).hidden ).toBe( false );
		expect( $( '.nsol-media__add' ).textContent ).toBe( 'Replace image' );
		expect( changed ).toHaveBeenCalled();
		expect( window.wp.media.mock.calls[ 0 ][ 0 ].library ).toEqual( { type: 'image' } );
	} );

	it( 'remove clears the value and the preview', () => {
		mockMedia( { id: 55, type: 'image', url: 'x.jpg' } );
		document.body.innerHTML = markup( '55' );
		initMedia( document );
		click( $( '.nsol-media__remove' ) );
		expect( $( '#i' ).value ).toBe( '' );
		expect( $( '.nsol-media__remove' ).hidden ).toBe( true );
		expect( $( '.nsol-media__add' ).textContent ).toBe( 'Add image' );
	} );

	it( 'escapes file names in the preview', () => {
		mockMedia( { id: 9, type: 'application', url: 'a.pdf', filename: '<b>evil</b>.pdf', title: 't' } );
		document.body.innerHTML = markup().replace( 'data-kind="image"', 'data-kind="file"' );
		initMedia( document );
		click( $( '.nsol-media__add' ) );
		expect( $( '.nsol-media__preview b' ) ).toBeNull();
		expect( $( '.nsol-media__preview a' ).textContent ).toBe( '<b>evil</b>.pdf' );
	} );

	it( 'does not throw when the media library is unavailable', () => {
		delete window.wp;
		document.body.innerHTML = markup();
		initMedia( document );
		expect( () => click( $( '.nsol-media__add' ) ) ).not.toThrow();
	} );
} );

/* ------------------------------------------------------------------ oembed + range */

describe( 'oembed', () => {
	it( 'previews inside a sandboxed iframe without same-origin access', async () => {
		apiFetch.mockResolvedValueOnce( { html: '<iframe src="https://video.example/embed/1"></iframe>' } );
		document.body.innerHTML = '<div class="nsol-oembed" data-width="" data-height="200"><input type="url" class="nsol-oembed__url" value="https://video.example/1"><div class="nsol-oembed__preview"></div></div>';
		initOembed( document );
		await wait();
		const frame = $( '.nsol-oembed__frame' );
		expect( frame ).not.toBeNull();
		const sandbox = frame.getAttribute( 'sandbox' );
		expect( sandbox ).toContain( 'allow-scripts' );
		expect( sandbox ).not.toContain( 'allow-same-origin' );
		expect( frame.style.height ).toBe( '200px' );
		expect( apiFetch.mock.calls[ 0 ][ 0 ].path ).toContain( 'url=https%3A%2F%2Fvideo.example%2F1' );
	} );

	it( 'shows the error and ignores non http urls', async () => {
		document.body.innerHTML = '<div class="nsol-oembed"><input type="url" class="nsol-oembed__url" value="javascript:alert(1)"><div class="nsol-oembed__preview"></div></div>';
		initOembed( document );
		await wait();
		expect( apiFetch ).not.toHaveBeenCalled();

		apiFetch.mockRejectedValueOnce( new Error( 'No embed is available for this URL.' ) );
		document.body.innerHTML = '<div class="nsol-oembed"><input type="url" class="nsol-oembed__url" value="https://nope.example/x"><div class="nsol-oembed__preview"></div></div>';
		initOembed( document );
		await wait();
		expect( $( '.nsol-oembed__preview' ).textContent ).toContain( 'No embed is available' );
	} );
} );

describe( 'range', () => {
	it( 'mirrors the slider value into its output', () => {
		document.body.innerHTML = '<div><input type="range" data-nsol-range value="5" min="0" max="10"><output class="nsol-cf-range-value">5</output></div>';
		initRange( document );
		const input = $( 'input' );
		input.value = '8';
		input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		expect( $( 'output' ).textContent ).toBe( '8' );
	} );
} );
