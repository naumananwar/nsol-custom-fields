import {
	generateKey,
	slugify,
	moveItem,
	replaceAt,
	removeAt,
	duplicateField,
	toPayload,
	summarizeLocation,
	newField,
} from '../util';

describe( 'generateKey', () => {
	it( 'matches the server key pattern and is unique', () => {
		const keys = new Set();
		for ( let i = 0; i < 100; i++ ) {
			const k = generateKey( 'field' );
			expect( k ).toMatch( /^field_nsol[0-9a-f]{14}$/ );
			keys.add( k );
		}
		expect( keys.size ).toBe( 100 );
		expect( generateKey( 'group' ) ).toMatch( /^group_nsol/ );
	} );
} );

describe( 'slugify', () => {
	it.each( [
		[ 'Hero Title', 'hero_title' ],
		[ '  Hello,  World!! ', 'hello_world' ],
		[ 'Café Menü', 'cafe_menu' ],
		[ '9 lives', 'f_9_lives' ],
		[ '', '' ],
		[ '---', '' ],
	] )( '%s -> %s', ( input, out ) => {
		expect( slugify( input ) ).toBe( out );
	} );
} );

describe( 'array helpers', () => {
	it( 'moveItem moves without mutating', () => {
		const a = [ 1, 2, 3, 4 ];
		expect( moveItem( a, 0, 2 ) ).toEqual( [ 2, 3, 1, 4 ] );
		expect( moveItem( a, 3, 0 ) ).toEqual( [ 4, 1, 2, 3 ] );
		expect( a ).toEqual( [ 1, 2, 3, 4 ] );
	} );
	it( 'moveItem ignores out of range and no-op moves', () => {
		const a = [ 1, 2 ];
		expect( moveItem( a, 0, 5 ) ).toBe( a );
		expect( moveItem( a, -1, 0 ) ).toBe( a );
		expect( moveItem( a, 1, 1 ) ).toBe( a );
	} );
	it( 'replaceAt / removeAt are immutable', () => {
		const a = [ 'a', 'b', 'c' ];
		expect( replaceAt( a, 1, 'x' ) ).toEqual( [ 'a', 'x', 'c' ] );
		expect( removeAt( a, 0 ) ).toEqual( [ 'b', 'c' ] );
		expect( a ).toEqual( [ 'a', 'b', 'c' ] );
	} );
} );

describe( 'fields', () => {
	const typeDef = { type: 'text', defaults: { default_value: '', placeholder: '', maxlength: '' } };

	it( 'newField starts with type defaults and a key', () => {
		const f = newField( typeDef, 'My Label' );
		expect( f ).toMatchObject( { type: 'text', label: 'My Label', name: 'my_label', required: false, _isNew: true } );
		expect( f.key ).toMatch( /^field_nsol/ );
	} );

	it( 'duplicateField gets a new key, unique name and drops the id', () => {
		const original = { id: 7, key: 'field_a', label: 'A', name: 'a', type: 'text' };
		const copy = duplicateField( original, [ original, { name: 'a_copy' } ] );
		expect( copy.key ).not.toBe( 'field_a' );
		expect( copy.id ).toBeUndefined();
		expect( copy.name ).toBe( 'a_copy2' );
		expect( copy.label ).toBe( 'A (copy)' );
		expect( original.name ).toBe( 'a' );
	} );

	it( 'toPayload strips UI-only properties', () => {
		const payload = toPayload( { title: 't', fields: [ { key: 'k', _isNew: true, _open: true, name: 'n', sub_fields: [ { key: 's', _isNew: true } ] } ] } );
		expect( payload.fields[ 0 ] ).toEqual( { key: 'k', name: 'n', sub_fields: [ { key: 's' } ] } );
	} );
} );

describe( 'summarizeLocation', () => {
	const params = [ { param: 'post_type', label: 'Post Type' } ];
	it( 'formats OR of AND groups', () => {
		const text = summarizeLocation(
			[ [ { param: 'post_type', operator: '==', value: 'page' }, { param: 'post_type', operator: '!=', value: 'x' } ], [ { param: 'post_type', operator: '==', value: 'post' } ] ],
			params
		);
		expect( text ).toBe( 'Post Type = page AND Post Type ≠ x  OR  Post Type = post' );
	} );
	it( 'returns empty string for no rules', () => {
		expect( summarizeLocation( [], params ) ).toBe( '' );
	} );
} );
