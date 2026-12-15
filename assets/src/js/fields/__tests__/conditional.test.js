import { ruleMatches, resolveVisibility, readFieldValue, initConditions, toList } from '../conditional';

// The same file drives the PHP tests (tests/Unit/ConditionalLogicTest.php).
const fixtures = require( '../../../../../tests/fixtures/conditional-cases.json' );

describe( 'rule fixtures shared with PHP', () => {
	it.each( fixtures.rules.map( ( c, i ) => [ `#${ i } ${ c.op } ${ JSON.stringify( c.actual ) }`, c ] ) )( '%s', ( _name, c ) => {
		expect( ruleMatches( c.op, c.actual, c.expected ) ).toBe( c.result );
	} );
} );

describe( 'visibility fixtures shared with PHP', () => {
	it.each( fixtures.visibility.map( ( c ) => [ c.name, c ] ) )( '%s', ( _name, c ) => {
		expect( resolveVisibility( c.fields, c.values ) ).toEqual( c.visible );
	} );
} );

describe( 'toList', () => {
	it( 'drops empties and non scalars', () => {
		expect( toList( [ 'a', '', 2, null, { x: 1 }, [ 3 ] ] ) ).toEqual( [ 'a', '2' ] );
	} );
} );

const field = ( key, type, inner, conditions ) =>
	`<div class="nsol-cf-field" data-key="${ key }" data-type="${ type }"${
		conditions ? ` data-conditions='${ JSON.stringify( conditions ) }'` : ''
	}><div class="nsol-cf-input">${ inner }</div></div>`;

const wait = ( ms = 40 ) => new Promise( ( r ) => setTimeout( r, ms ) );

describe( 'readFieldValue', () => {
	const read = ( type, inner ) => {
		document.body.innerHTML = field( 'field_x', type, inner );
		return readFieldValue( document.querySelector( '.nsol-cf-field' ) );
	};

	it( 'text', () => expect( read( 'text', '<input type="text" value="hi">' ) ).toBe( 'hi' ) );
	it( 'select', () =>
		expect( read( 'select', '<select><option value="a">A</option><option value="b" selected>B</option></select>' ) ).toBe( 'b' ) );
	it( 'multi select returns a list', () =>
		expect( read( 'select', '<select multiple><option value="a" selected>A</option><option value="b" selected>B</option></select>' ) ).toEqual( [ 'a', 'b' ] ) );
	it( 'checkbox list ignores the empty marker and unchecked boxes', () =>
		expect( read( 'checkbox', '<input type="hidden" value=""><input type="checkbox" value="a" checked><input type="checkbox" value="b">' ) ).toEqual( [ 'a' ] ) );
	it( 'checkbox list with nothing checked is an empty list', () =>
		expect( read( 'checkbox', '<input type="hidden" value=""><input type="checkbox" value="a">' ) ).toEqual( [] ) );
	it( 'radio', () =>
		expect( read( 'radio', '<input type="hidden" value=""><input type="radio" name="r" value="a"><input type="radio" name="r" value="b" checked>' ) ).toBe( 'b' ) );
	it( 'true/false ticked and unticked', () => {
		expect( read( 'true_false', '<input type="hidden" value="0"><input type="checkbox" value="1" checked>' ) ).toBe( '1' );
		expect( read( 'true_false', '<input type="hidden" value="0"><input type="checkbox" value="1">' ) ).toBe( '0' );
	} );
	it( 'picker multiple lists ids', () =>
		expect( read( 'post_object', '<input type="hidden" class="nsol-picker__marker" value=""><input type="hidden" value="4"><input type="hidden" value="9">' ) ).toEqual( [ '4', '9' ] ) );
	it( 'link only looks at the URL', () =>
		expect( read( 'link', '<input name="x[url]" value=""><input name="x[title]" value="Title">' ) ).toBe( '' ) );
	it( 'google map only looks at the address', () =>
		expect( read( 'google_map', '<input name="x[address]" value="Berlin"><input name="x[lat]" value="1">' ) ).toBe( 'Berlin' ) );
} );

describe( 'initConditions', () => {
	const markup = () =>
		'<div class="nsol-cf-fields">' +
		field( 'field_a', 'text', '<input type="text" name="a" value="y">' ) +
		field( 'field_b', 'text', '<input type="text" name="b" value="kept">', [ [ { field: 'field_a', operator: '==', value: 'x' } ] ] ) +
		field( 'field_c', 'text', '<input type="text" name="c">', [ [ { field: 'field_b', operator: '==', value: 'kept' } ] ] ) +
		'</div>';

	it( 'hides and disables fields whose condition fails, including chained dependents', async () => {
		document.body.innerHTML = markup();
		initConditions( document );
		const b = document.querySelector( '[data-key="field_b"]' );
		const c = document.querySelector( '[data-key="field_c"]' );
		expect( b.classList.contains( 'nsol-cf-hidden' ) ).toBe( true );
		expect( b.hidden ).toBe( true );
		expect( b.querySelector( 'input' ).disabled ).toBe( true );
		expect( c.classList.contains( 'nsol-cf-hidden' ) ).toBe( true );
	} );

	it( 'reacts to typing: shows, re-enables, and restores only what it disabled', async () => {
		document.body.innerHTML = markup();
		const c = document.querySelector( '[data-key="field_c"] input' );
		c.disabled = true; // disabled by someone else; must stay disabled.
		initConditions( document );

		const a = document.querySelector( '[data-key="field_a"] input' );
		a.value = 'x';
		a.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		await wait();

		const b = document.querySelector( '[data-key="field_b"]' );
		expect( b.classList.contains( 'nsol-cf-hidden' ) ).toBe( false );
		expect( b.hidden ).toBe( false );
		expect( b.querySelector( 'input' ).disabled ).toBe( false );
		expect( document.querySelector( '[data-key="field_c"]' ).classList.contains( 'nsol-cf-hidden' ) ).toBe( false );
		expect( c.disabled ).toBe( true );

		a.value = 'z';
		a.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		await wait();
		expect( b.classList.contains( 'nsol-cf-hidden' ) ).toBe( true );
		expect( b.querySelector( 'input' ).disabled ).toBe( true );
	} );

	it( 'does nothing for groups without conditions', () => {
		document.body.innerHTML = '<div class="nsol-cf-fields">' + field( 'field_a', 'text', '<input value="1">' ) + '</div>';
		initConditions( document );
		expect( document.querySelector( '.nsol-cf-hidden' ) ).toBeNull();
	} );

	it( 'tolerates malformed condition data', () => {
		document.body.innerHTML =
			'<div class="nsol-cf-fields">' +
			'<div class="nsol-cf-field" data-key="field_a" data-type="text" data-conditions="{not json"><div class="nsol-cf-input"><input value="1"></div></div>' +
			'</div>';
		expect( () => initConditions( document ) ).not.toThrow();
		expect( document.querySelector( '.nsol-cf-hidden' ) ).toBeNull();
	} );

	it( 'emits a visibility event for tabs to react to', async () => {
		document.body.innerHTML = markup();
		const seen = jest.fn();
		document.addEventListener( 'nsol:visibility', seen );
		initConditions( document );
		expect( seen ).toHaveBeenCalled();
		expect( seen.mock.calls[ 0 ][ 0 ].detail.visible ).toEqual( { field_a: true, field_b: false, field_c: false } );
		document.removeEventListener( 'nsol:visibility', seen );
	} );
} );
