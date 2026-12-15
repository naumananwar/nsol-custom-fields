/**
 * Conditional logic. The pure functions mirror src/Fields/ConditionalLogic.php and
 * FieldValidator::visibility(); tests/fixtures/conditional-cases.json is run against both.
 */

/** Normalise a value into a list of non-empty strings. */
export function toList( actual ) {
	if ( actual === null || actual === undefined || actual === '' ) {
		return [];
	}
	const items = Array.isArray( actual ) ? actual : [ actual ];
	return items
		.filter( ( v ) => [ 'string', 'number', 'boolean' ].includes( typeof v ) && String( v ) !== '' )
		.map( ( v ) => String( v ) );
}

function regex( pattern ) {
	try {
		return new RegExp( pattern, 'u' );
	} catch ( e ) {
		return null;
	}
}

export function ruleMatches( operator, actual, expected ) {
	const values = toList( actual );
	switch ( operator ) {
		case '==empty':
			return values.length === 0;
		case '!=empty':
			return values.length !== 0;
		case '==':
			return values.includes( expected );
		case '!=':
			return ! values.includes( expected );
		case '==contains':
			return expected !== '' && values.some( ( v ) => v.includes( expected ) );
		case '==pattern': {
			if ( expected === '' ) {
				return false;
			}
			const re = regex( expected );
			return re !== null && values.some( ( v ) => re.test( v ) );
		}
		default:
			return false;
	}
}

/** OR of AND groups; empty logic is always visible. */
export function isVisible( logic, values ) {
	if ( ! logic || logic.length === 0 ) {
		return true;
	}
	return logic.some( ( group ) =>
		group.every( ( rule ) => ruleMatches( rule.operator, values[ rule.field ] ?? null, String( rule.value ?? '' ) ) )
	);
}

/**
 * Visibility of every field (see FieldValidator::visibility for the semantics).
 *
 * @param {Array}  fields [{key,type,conditional_logic}] in display order.
 * @param {Object} values key => value.
 * @return {Object} key => boolean
 */
export function resolveVisibility( fields, values ) {
	let visible = {};
	fields.forEach( ( f ) => {
		visible[ f.key ] = true;
	} );
	for ( let i = 0; i < fields.length + 1; i++ ) {
		const effective = {};
		Object.keys( values ).forEach( ( key ) => {
			effective[ key ] = ( visible[ key ] ?? true ) ? values[ key ] : null;
		} );
		const next = {};
		let tabOpen = true;
		fields.forEach( ( f ) => {
			const own = isVisible( f.conditional_logic, effective );
			if ( f.type === 'tab' ) {
				tabOpen = own;
				next[ f.key ] = own;
			} else {
				next[ f.key ] = own && tabOpen;
			}
		} );
		const same = fields.every( ( f ) => next[ f.key ] === visible[ f.key ] );
		visible = next;
		if ( same ) {
			break;
		}
	}
	return visible;
}

/* ------------------------------------------------------------------ DOM binding */

// Fields that hold no single comparable value: they never take part in conditions.
const PRESENTATIONAL = [ 'tab', 'accordion', 'message', 'repeater', 'group', 'flexible_content', 'clone' ];

/**
 * Current value of a field wrapper, in the shape the rules expect (string or list of strings).
 */
export function readFieldValue( wrapper ) {
	const type = wrapper.dataset.type;
	const controls = Array.from( wrapper.querySelectorAll( 'input, select, textarea' ) );
	const values = [];
	let multi = false;

	controls.forEach( ( el ) => {
		if ( el.type === 'checkbox' ) {
			if ( type === 'true_false' ) {
				values.push( el.checked ? '1' : '0' );
			} else {
				multi = true;
				if ( el.checked ) {
					values.push( el.value );
				}
			}
		} else if ( el.type === 'radio' ) {
			if ( el.checked ) {
				values.push( el.value );
			}
		} else if ( el.tagName === 'SELECT' ) {
			if ( el.multiple ) {
				multi = true;
			}
			Array.from( el.selectedOptions ).forEach( ( o ) => values.push( o.value ) );
		} else if ( el.type === 'hidden' ) {
			if ( el.classList.contains( 'nsol-picker__marker' ) ) {
				multi = true;
			}
			// true_false has a hidden 0 next to its checkbox; the checkbox already reported.
			if ( type !== 'true_false' ) {
				values.push( el.value );
			}
		} else if ( type === 'link' && ! el.name.endsWith( '[url]' ) ) {
			// Only the URL decides whether a link has a value.
		} else if ( type === 'google_map' && ! el.name.endsWith( '[address]' ) ) {
			// Only the address.
		} else {
			values.push( el.value );
		}
	} );

	if ( type === 'true_false' ) {
		return values[ 0 ] ?? '0';
	}
	const cleaned = values.filter( ( v ) => v !== '' );
	if ( multi ) {
		return cleaned;
	}
	return cleaned.length ? cleaned[ 0 ] : '';
}

/** Wire conditional logic for every field container inside root. */
export function initConditions( root = document ) {
	root.querySelectorAll( '.nsol-cf-fields' ).forEach( ( container ) => {
		if ( container.dataset.nsolCond ) {
			return;
		}
		const wrappers = Array.from( container.querySelectorAll( ':scope > .nsol-cf-field[data-key]' ) );
		if ( ! wrappers.some( ( w ) => w.dataset.conditions ) ) {
			return;
		}
		container.dataset.nsolCond = '1';
		const meta = wrappers.map( ( w ) => {
			let logic = [];
			try {
				logic = w.dataset.conditions ? JSON.parse( w.dataset.conditions ) : [];
			} catch ( e ) {
				logic = [];
			}
			return { key: w.dataset.key, type: w.dataset.type, conditional_logic: logic, el: w };
		} );

		let queued = false;
		const update = () => {
			queued = false;
			const values = {};
			meta.forEach( ( m ) => {
				if ( ! PRESENTATIONAL.includes( m.type ) ) {
					values[ m.key ] = readFieldValue( m.el );
				}
			} );
			const visible = resolveVisibility( meta, values );
			meta.forEach( ( m ) => setVisible( m.el, visible[ m.key ] ) );
			container.dispatchEvent( new CustomEvent( 'nsol:visibility', { bubbles: true, detail: { visible } } ) );
		};
		const schedule = () => {
			if ( ! queued ) {
				queued = true;
				window.requestAnimationFrame( update );
			}
		};

		container.addEventListener( 'input', schedule );
		container.addEventListener( 'change', schedule );
		container.addEventListener( 'nsol:change', schedule );
		update();
	} );
}

function setVisible( wrapper, visible ) {
	wrapper.classList.toggle( 'nsol-cf-hidden', ! visible );
	wrapper.hidden = ! visible;
	wrapper.querySelectorAll( 'input, select, textarea' ).forEach( ( el ) => {
		if ( ! visible && ! el.disabled ) {
			el.disabled = true;
			el.dataset.nsolDisabled = '1';
		} else if ( visible && el.dataset.nsolDisabled === '1' ) {
			el.disabled = false;
			delete el.dataset.nsolDisabled;
		}
	} );
}
