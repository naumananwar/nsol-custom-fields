/**
 * Pure helpers for the builder.
 */

/** Random key such as field_nsol1a2b3c4d5e6f70 (matches MetaKeyResolver::generate_key). */
export function generateKey( kind = 'field' ) {
	const bytes = new Uint8Array( 7 );
	( window.crypto || window.msCrypto ).getRandomValues( bytes );
	const hex = Array.from( bytes, ( b ) => b.toString( 16 ).padStart( 2, '0' ) ).join( '' );
	return `${ kind }_nsol${ hex }`;
}

/** "Hero Title!" -> "hero_title". Names must start with a letter or underscore. */
export function slugify( label ) {
	let slug = String( label )
		.normalize( 'NFKD' )
		.replace( /[̀-ͯ]/g, '' )
		.toLowerCase()
		.replace( /[^a-z0-9]+/g, '_' )
		.replace( /^_+|_+$/g, '' );
	if ( /^[0-9]/.test( slug ) ) {
		slug = `f_${ slug }`;
	}
	return slug;
}

/** Move an item inside an array without mutating it. */
export function moveItem( list, from, to ) {
	if ( from === to || from < 0 || to < 0 || from >= list.length || to >= list.length ) {
		return list;
	}
	const next = list.slice();
	const [ item ] = next.splice( from, 1 );
	next.splice( to, 0, item );
	return next;
}

/** Replace one item immutably. */
export function replaceAt( list, index, value ) {
	const next = list.slice();
	next[ index ] = value;
	return next;
}

/** Remove one item immutably. */
export function removeAt( list, index ) {
	return list.filter( ( _, i ) => i !== index );
}

/** A new, blank field of a given type definition. */
export function newField( typeDef, label = '' ) {
	const nested = typeDef.supports?.sub_fields;
	return {
		key: generateKey( 'field' ),
		label,
		name: label ? slugify( label ) : '',
		type: typeDef.type,
		instructions: '',
		required: false,
		wrapper: { width: '', class: '', id: '' },
		conditional_logic: [],
		...( nested === 'fields' ? { sub_fields: [] } : {} ),
		...( nested === 'layouts' ? { layouts: [] } : {} ),
		...typeDef.defaults,
		_isNew: true,
	};
}

/** Every field in a list including all descendants (also inside flexible content layouts). */
export function flattenFields( fields ) {
	const out = [];
	( fields || [] ).forEach( ( f ) => {
		out.push( f );
		out.push( ...flattenFields( f.sub_fields ) );
		( f.layouts || [] ).forEach( ( l ) => out.push( ...flattenFields( l.sub_fields ) ) );
	} );
	return out;
}

function remapFields( fields, map ) {
	return ( fields || [] ).map( ( f ) => {
		const { id, ...rest } = f; // eslint-disable-line no-unused-vars
		const copy = {
			...rest,
			key: map[ f.key ] || f.key,
			_isNew: true,
			conditional_logic: ( f.conditional_logic || [] ).map( ( group ) =>
				group.map( ( rule ) => ( { ...rule, field: map[ rule.field ] || rule.field } ) )
			),
		};
		if ( f.sub_fields ) {
			copy.sub_fields = remapFields( f.sub_fields, map );
		}
		if ( f.layouts ) {
			copy.layouts = f.layouts.map( ( l ) => ( { ...l, key: generateKey( 'layout' ), sub_fields: remapFields( l.sub_fields, map ) } ) );
		}
		return copy;
	} );
}

/** Copy a list of fields with fresh keys; conditional logic between the copies follows the new keys. */
export function rekeyFields( fields ) {
	const map = {};
	flattenFields( fields ).forEach( ( f ) => {
		map[ f.key ] = generateKey( 'field' );
	} );
	return remapFields( JSON.parse( JSON.stringify( fields ) ), map );
}

function uniqueName( base, taken ) {
	let name = `${ base }_copy`;
	let n = 2;
	while ( taken.has( name ) ) {
		name = `${ base }_copy${ n++ }`;
	}
	return name;
}

/** A deep copy of a field with fresh keys (including everything inside it) and a unique name among siblings. */
export function duplicateField( field, siblings ) {
	const [ copy ] = rekeyFields( [ field ] );
	copy.name = uniqueName( field.name, new Set( siblings.map( ( f ) => f.name ) ) );
	copy.label = `${ field.label } (copy)`;
	return copy;
}

/** A blank flexible content layout. */
export function newLayout() {
	return { key: generateKey( 'layout' ), name: '', label: '', display: 'block', min: '', max: '', sub_fields: [], _isNew: true };
}

/** A copy of a layout with fresh keys, a unique name among its siblings and copied sub fields. */
export function duplicateLayout( layout, siblings ) {
	const wrapper = rekeyFields( [ { key: 'field_nsol_layout_wrapper', name: '_', label: '_', type: 'group', sub_fields: layout.sub_fields } ] )[ 0 ];
	return {
		...JSON.parse( JSON.stringify( layout ) ),
		key: generateKey( 'layout' ),
		name: uniqueName( layout.name, new Set( siblings.map( ( l ) => l.name ) ) ),
		label: `${ layout.label } (copy)`,
		sub_fields: wrapper.sub_fields,
		_isNew: true,
	};
}

/** A blank group. */
export function newGroup() {
	return {
		key: '',
		title: '',
		description: '',
		active: true,
		menu_order: 0,
		location: [ [ { param: 'post_type', operator: '==', value: 'post' } ] ],
		position: 'normal',
		style: 'default',
		label_placement: 'top',
		instruction_placement: 'label',
		wc_panel: 'metabox',
		wc_output: 'none',
		fields: [],
	};
}

/** Strip UI-only properties before sending to the server. */
export function toPayload( group ) {
	const clean = ( fields ) =>
		fields.map( ( { _isNew, _open, ...rest } ) => ( {
			...rest,
			...( Array.isArray( rest.sub_fields ) ? { sub_fields: clean( rest.sub_fields ) } : {} ),
			...( Array.isArray( rest.layouts )
				? { layouts: rest.layouts.map( ( { _isNew: ln, ...layout } ) => ( { ...layout, sub_fields: clean( layout.sub_fields || [] ) } ) ) }
				: {} ),
		} ) );
	return { ...group, fields: clean( group.fields ) };
}

/** Human readable summary of a location, e.g. "Post Type is equal to page". */
export function summarizeLocation( location, params ) {
	if ( ! location || location.length === 0 ) {
		return '';
	}
	const label = ( p ) => params.find( ( x ) => x.param === p )?.label || p;
	return location
		.map( ( rules ) =>
			rules
				.map( ( r ) => `${ label( r.param ) } ${ r.operator === '!=' ? '≠' : '=' } ${ r.value }` )
				.join( ' AND ' )
		)
		.join( '  OR  ' );
}
