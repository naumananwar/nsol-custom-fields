/**
 * Repeater and flexible content rows.
 *
 * New rows are cloned from inert <template> elements; every input name/id in a template contains a token
 * (`__NSOLROW_{field key}__`) that is replaced by a fresh row id. Other modules react to events fired on the row:
 *   nsol:row-added          a row was created and inserted (initialise its widgets)
 *   nsol:row-before-move    a row is about to be moved or removed in the DOM (tear down TinyMCE)
 *   nsol:row-after-move     the row has moved (set TinyMCE up again)
 *   nsol:row-removing       a row is about to be deleted
 *   nsol:row-values-copied  a duplicate has received the values of its source
 */

const TEXT_TYPES = [ 'text', 'email', 'url', 'textarea', 'number', 'password', 'select', 'radio' ];

let uid = 0;

export function initRows( root = document ) {
	root.querySelectorAll( '.nsol-rows' ).forEach( ( box ) => {
		if ( box.dataset.nsolInit ) {
			return;
		}
		box.dataset.nsolInit = '1';
		box._nsolRows = new Rows( box );
	} );
}

/** Rows boxes directly inside a container (not inside another rows box). */
function topLevelBoxes( container ) {
	return Array.from( container.querySelectorAll( '.nsol-rows' ) ).filter( ( b ) => {
		const parentBox = b.parentElement.closest( '.nsol-rows' );
		return ! parentBox || ! container.contains( parentBox ) || parentBox === container;
	} );
}

function isInsideNestedBox( el, container ) {
	const box = el.closest( '.nsol-rows' );
	return !! box && container.contains( box ) && box !== container;
}

const fire = ( el, name, detail = {} ) => el.dispatchEvent( new CustomEvent( name, { bubbles: true, detail } ) );

class Rows {
	constructor( box ) {
		this.box = box;
		this.list = box.querySelector( ':scope > .nsol-rows__list' );
		this.templates = Array.from( box.querySelectorAll( ':scope > template.nsol-rows__template' ) );
		this.token = box.dataset.token;
		this.min = parseInt( box.dataset.min || '0', 10 );
		this.max = parseInt( box.dataset.max || '0', 10 );
		this.summaryKey = box.dataset.summary || '';
		this.flexible = box.classList.contains( 'nsol-flexible' );
		this.addBtn = box.querySelector( ':scope > .nsol-rows__footer .nsol-rows__add, :scope > .nsol-rows__footer .nsol-flexible__add' );
		this.menu = box.querySelector( ':scope > .nsol-rows__footer .nsol-flexible__layouts' );
		this.dragging = null;

		this.bind();
		// Make sure the minimum is satisfied even when the server rendered fewer rows.
		while ( this.rows().length < this.min && this.templates.length === 1 ) {
			this.insert( this.build( this.templates[ 0 ] ), null, false );
		}
		this.refresh();
	}

	rows() {
		return Array.from( this.list.children ).filter( ( c ) => c.classList.contains( 'nsol-rows__row' ) );
	}

	ownRow( el ) {
		const row = el.closest( '.nsol-rows__row' );
		return row && row.parentElement === this.list ? row : null;
	}

	templateFor( layout ) {
		if ( ! this.flexible ) {
			return this.templates[ 0 ];
		}
		return this.templates.find( ( t ) => t.dataset.layout === layout );
	}

	layoutCount( layout ) {
		return this.rows().filter( ( r ) => r.dataset.layout === layout ).length;
	}

	canAdd( layout ) {
		if ( this.max > 0 && this.rows().length >= this.max ) {
			return false;
		}
		if ( this.flexible && layout ) {
			const tpl = this.templateFor( layout );
			const lmax = parseInt( tpl?.dataset.max || '0', 10 );
			if ( lmax > 0 && this.layoutCount( layout ) >= lmax ) {
				return false;
			}
		}
		return true;
	}

	/* ------------------------------------------------------------ building */

	build( template ) {
		const id = `row-n${ ++uid }${ Math.random().toString( 36 ).slice( 2, 6 ) }`;
		const holder = document.createElement( 'div' );
		holder.innerHTML = template.innerHTML.split( this.token ).join( id );
		return holder.firstElementChild;
	}

	insert( row, after, announce = true ) {
		if ( after ) {
			after.after( row );
		} else {
			this.list.appendChild( row );
		}
		if ( announce ) {
			fire( row, 'nsol:row-added' );
		}
		return row;
	}

	add( layout, after = null ) {
		if ( ! this.canAdd( layout ) ) {
			return null;
		}
		const template = this.templateFor( layout );
		if ( ! template ) {
			return null;
		}
		const row = this.insert( this.build( template ), after );
		this.refresh();
		return row;
	}

	remove( row, force = false ) {
		if ( ! force && this.rows().length <= this.min ) {
			return;
		}
		fire( row, 'nsol:row-removing' );
		row.remove();
		this.refresh();
	}

	move( row, delta ) {
		const rows = this.rows();
		const index = rows.indexOf( row );
		const target = rows[ index + delta ];
		if ( ! target ) {
			return;
		}
		fire( row, 'nsol:row-before-move' );
		if ( delta < 0 ) {
			target.before( row );
		} else {
			target.after( row );
		}
		fire( row, 'nsol:row-after-move' );
		this.refresh();
		row.querySelector( ':scope > .nsol-rows__header button:not([disabled])' )?.focus();
	}

	duplicate( row ) {
		if ( ! this.canAdd( row.dataset.layout ) ) {
			return null;
		}
		const template = this.templateFor( row.dataset.layout );
		if ( ! template ) {
			return null;
		}
		if ( window.tinyMCE?.triggerSave ) {
			window.tinyMCE.triggerSave();
		}
		const copy = this.insert( this.build( template ), row );
		copyInto( row, copy );
		fire( copy, 'nsol:row-values-copied' );
		this.refresh();
		return copy;
	}

	/* ------------------------------------------------------------ state */

	refresh() {
		const rows = this.rows();
		rows.forEach( ( row, i ) => {
			const idx = row.querySelector( ':scope > .nsol-rows__header .nsol-rows__index' );
			if ( idx ) {
				idx.textContent = String( i + 1 );
			}
			row.querySelector( ':scope > .nsol-rows__header .nsol-rows__up' ).disabled = i === 0;
			row.querySelector( ':scope > .nsol-rows__header .nsol-rows__down' ).disabled = i === rows.length - 1;
			row.querySelector( ':scope > .nsol-rows__header .nsol-rows__remove' ).disabled = rows.length <= this.min;
			row.querySelector( ':scope > .nsol-rows__header .nsol-rows__duplicate' ).disabled = ! this.canAdd( row.dataset.layout );
			this.updateSummary( row );
		} );
		if ( this.addBtn ) {
			this.addBtn.disabled = this.max > 0 && rows.length >= this.max;
		}
		if ( this.menu ) {
			this.menu.querySelectorAll( 'button[data-layout]' ).forEach( ( b ) => {
				b.disabled = ! this.canAdd( b.dataset.layout );
			} );
		}
		this.box.dispatchEvent( new CustomEvent( 'nsol:change', { bubbles: true } ) );
	}

	updateSummary( row ) {
		const out = row.querySelector( ':scope > .nsol-rows__header .nsol-rows__summary' );
		if ( ! out ) {
			return;
		}
		const body = row.querySelector( ':scope > .nsol-rows__body > .nsol-cf-fields' );
		let text = '';
		if ( body ) {
			const own = Array.from( body.querySelectorAll( ':scope > .nsol-cf-field[data-key]' ) );
			const pick = this.summaryKey
				? own.filter( ( f ) => f.dataset.key === this.summaryKey )
				: own.filter( ( f ) => TEXT_TYPES.includes( f.dataset.type ) );
			for ( const field of pick ) {
				const control = field.querySelector( 'input:not([type="hidden"]):not([type="checkbox"]):not([type="radio"]), textarea, select' ) || field.querySelector( 'input[type="radio"]:checked' );
				if ( control ) {
					text = control.tagName === 'SELECT' ? control.selectedOptions[ 0 ]?.textContent || '' : control.value;
				}
				if ( text ) {
					break;
				}
			}
		}
		out.textContent = text ? ` — ${ text.length > 60 ? `${ text.slice( 0, 57 ) }…` : text }` : '';
	}

	toggle( row, collapsed ) {
		const next = collapsed ?? ! row.classList.contains( 'is-collapsed' );
		row.classList.toggle( 'is-collapsed', next );
		const btn = row.querySelector( ':scope > .nsol-rows__header .nsol-rows__toggle' );
		btn?.setAttribute( 'aria-expanded', next ? 'false' : 'true' );
		const body = row.querySelector( ':scope > .nsol-rows__body' );
		if ( body ) {
			body.hidden = next;
		}
	}

	/* ------------------------------------------------------------ events */

	bind() {
		this.box.addEventListener( 'click', ( e ) => {
			const target = e.target.closest( 'button' );
			if ( ! target ) {
				return;
			}
			// Add buttons belong to this box only when they are in its own footer.
			if ( target === this.addBtn && ! this.flexible ) {
				this.add();
				return;
			}
			if ( target === this.addBtn && this.flexible ) {
				this.toggleMenu();
				return;
			}
			if ( this.menu && this.menu.contains( target ) && target.dataset.layout ) {
				const row = this.add( target.dataset.layout );
				this.toggleMenu( false );
				row?.querySelector( 'input:not([type="hidden"]), select, textarea' )?.focus();
				return;
			}
			const row = this.ownRow( target );
			if ( ! row ) {
				return;
			}
			if ( target.classList.contains( 'nsol-rows__remove' ) ) {
				this.remove( row );
			} else if ( target.classList.contains( 'nsol-rows__up' ) ) {
				this.move( row, -1 );
			} else if ( target.classList.contains( 'nsol-rows__down' ) ) {
				this.move( row, 1 );
			} else if ( target.classList.contains( 'nsol-rows__duplicate' ) ) {
				this.duplicate( row );
			} else if ( target.closest( '.nsol-rows__toggle' ) ) {
				this.toggle( row );
			}
		} );

		this.list.addEventListener( 'input', ( e ) => {
			const row = this.ownRow( e.target );
			if ( row ) {
				this.updateSummary( row );
			}
		} );
		this.list.addEventListener( 'change', ( e ) => {
			const row = this.ownRow( e.target );
			if ( row ) {
				this.updateSummary( row );
			}
		} );

		if ( this.menu ) {
			document.addEventListener( 'mousedown', ( e ) => {
				if ( ! this.menu.hidden && ! this.menu.contains( e.target ) && e.target !== this.addBtn ) {
					this.toggleMenu( false );
				}
			} );
			this.box.addEventListener( 'keydown', ( e ) => {
				if ( e.key === 'Escape' && ! this.menu.hidden ) {
					this.toggleMenu( false );
					this.addBtn.focus();
				}
			} );
		}

		this.bindDrag();
	}

	toggleMenu( open ) {
		const next = open ?? this.menu.hidden;
		this.menu.hidden = ! next;
		this.addBtn.setAttribute( 'aria-expanded', next ? 'true' : 'false' );
		if ( next ) {
			this.menu.querySelector( 'button:not([disabled])' )?.focus();
		}
	}

	bindDrag() {
		this.list.addEventListener( 'dragstart', ( e ) => {
			const handle = e.target.closest?.( '.nsol-rows__handle' );
			const row = handle ? this.ownRow( handle ) : null;
			if ( ! row ) {
				return;
			}
			this.dragging = row;
			e.dataTransfer.effectAllowed = 'move';
			e.dataTransfer.setData( 'text/plain', row.dataset.rowId );
			if ( e.dataTransfer.setDragImage ) {
				e.dataTransfer.setDragImage( row, 10, 10 );
			}
			fire( row, 'nsol:row-before-move' );
			row.classList.add( 'is-dragging' );
		} );
		this.list.addEventListener( 'dragover', ( e ) => {
			if ( ! this.dragging ) {
				return;
			}
			e.preventDefault();
			const over = this.ownRow( e.target );
			if ( over && over !== this.dragging ) {
				const rect = over.getBoundingClientRect();
				const after = e.clientY > rect.top + rect.height / 2;
				this.list.insertBefore( this.dragging, after ? over.nextSibling : over );
			}
		} );
		const finish = () => {
			if ( ! this.dragging ) {
				return;
			}
			const row = this.dragging;
			this.dragging = null;
			row.classList.remove( 'is-dragging' );
			fire( row, 'nsol:row-after-move' );
			this.refresh();
		};
		this.list.addEventListener( 'dragend', finish );
		this.list.addEventListener( 'drop', ( e ) => {
			if ( this.dragging ) {
				e.preventDefault();
				finish();
			}
		} );
	}
}

/* ---------------------------------------------------------------------------- duplicate: copy values */

/**
 * Copy the values of one row (container) into a freshly built row with the same structure. Nested repeaters get the
 * same number of rows first; widgets with their own DOM state (pickers, media, galleries) copy that state; the
 * remaining inputs are paired by position.
 */
export function copyInto( src, dst ) {
	const srcBoxes = topLevelBoxes( src );
	const dstBoxes = topLevelBoxes( dst );
	srcBoxes.forEach( ( sBox, i ) => {
		const dBox = dstBoxes[ i ];
		if ( ! dBox || ! dBox._nsolRows ) {
			return;
		}
		const sRows = sBox._nsolRows.rows();
		let dRows = dBox._nsolRows.rows();
		// Match the number of rows (the new row may have been created with its minimum).
		while ( dRows.length > sRows.length ) {
			dBox._nsolRows.remove( dRows[ dRows.length - 1 ], true );
			dRows = dBox._nsolRows.rows();
		}
		sRows.forEach( ( sRow, r ) => {
			const dRow = dRows[ r ] || dBox._nsolRows.add( sRow.dataset.layout );
			if ( dRow ) {
				copyInto( sRow, dRow );
			}
		} );
	} );

	// Widgets with their own state.
	[ '.nsol-picker', '.nsol-media', '.nsol-gallery' ].forEach( ( sel ) => {
		const s = Array.from( src.querySelectorAll( sel ) ).filter( ( el ) => ! isInsideNestedBox( el, src ) );
		const d = Array.from( dst.querySelectorAll( sel ) ).filter( ( el ) => ! isInsideNestedBox( el, dst ) );
		s.forEach( ( el, i ) => {
			const api = el._nsolWidget;
			if ( api && d[ i ]?._nsolWidget ) {
				d[ i ]._nsolWidget.setState( api.getState() );
			}
		} );
	} );

	// Everything else, by position.
	const own = ( root ) =>
		Array.from( root.querySelectorAll( 'input, select, textarea' ) ).filter(
			( el ) => ! isInsideNestedBox( el, root ) && ! el.closest( '.nsol-picker, .nsol-media, .nsol-gallery' ) && ! [ 'button', 'submit' ].includes( el.type )
		);
	const s = own( src );
	const d = own( dst );
	if ( s.length !== d.length ) {
		return;
	}
	s.forEach( ( from, i ) => {
		const to = d[ i ];
		if ( to.type === 'checkbox' || to.type === 'radio' ) {
			to.checked = from.checked;
		} else if ( to.tagName === 'SELECT' ) {
			Array.from( to.options ).forEach( ( o, n ) => {
				o.selected = from.options[ n ]?.selected ?? false;
			} );
		} else if ( to.name.endsWith( '[_layout]' ) ) {
			// Identical by construction; never overwritten.
		} else {
			to.value = from.value;
			if ( to.classList.contains( 'nsol-color-picker' ) && window.jQuery?.fn?.wpColorPicker && to.value ) {
				window.jQuery( to ).wpColorPicker( 'color', to.value );
			}
		}
	} );
	// Let conditional logic (listening on each fields container, below the row) see the copied values.
	dst.querySelectorAll( '.nsol-cf-fields' ).forEach( ( container ) => {
		container.dispatchEvent( new CustomEvent( 'nsol:change', { bubbles: true } ) );
	} );
}
