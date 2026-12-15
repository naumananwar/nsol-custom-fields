import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';
import { __ } from '@wordpress/i18n';

/**
 * Searchable picker: single or multiple, static choices or REST search, sortable selection.
 * Server markup: PickerRenderer.php.
 */
export function initPickers( root = document ) {
	root.querySelectorAll( '.nsol-picker' ).forEach( ( picker ) => {
		if ( picker.dataset.nsolInit ) {
			return;
		}
		picker.dataset.nsolInit = '1';
		new Picker( picker );
	} );
}

class Picker {
	constructor( el ) {
		this.el = el;
		this.multiple = el.dataset.multiple === '1';
		this.source = el.dataset.source;
		this.name = el.dataset.name;
		this.field = el.dataset.field;
		this.max = parseInt( el.dataset.max || '0', 10 );
		this.sortable = el.dataset.sortable === '1';
		this.choices = this.source === 'static' ? JSON.parse( el.dataset.choices || '[]' ) : [];
		this.search = el.querySelector( '.nsol-picker__search' );
		this.results = el.querySelector( '.nsol-picker__results' );
		this.list = el.querySelector( '.nsol-picker__selected' );
		this.valueInput = el.querySelector( '.nsol-picker__value' );
		this.current = el.querySelector( '.nsol-picker__current' );
		this.defaultPlaceholder = this.search.placeholder;
		this.items = [];
		this.active = -1;
		this.page = 1;
		this.query = '';
		this.timer = null;
		this.token = 0;

		this.search.addEventListener( 'focus', () => this.run( true ) );
		this.search.addEventListener( 'input', () => {
			clearTimeout( this.timer );
			this.timer = setTimeout( () => this.run( true ), 250 );
		} );
		this.search.addEventListener( 'keydown', ( e ) => this.onKey( e ) );
		document.addEventListener( 'mousedown', ( e ) => {
			if ( ! this.el.contains( e.target ) ) {
				this.close();
			}
		} );
		this.el.addEventListener( 'click', ( e ) => {
			if ( e.target.closest( '.nsol-picker__remove' ) ) {
				this.remove( e.target.closest( 'li' ) );
			}
		} );
		if ( this.multiple && this.sortable ) {
			this.makeSortable();
		}
		this.updateState();
		el._nsolWidget = {
			getState: () => this.getState(),
			setState: ( state ) => this.setState( state ),
		};
	}

	/** Selected items as [{id,label}]. */
	getState() {
		if ( this.multiple ) {
			return Array.from( this.list.querySelectorAll( 'li' ) ).map( ( li ) => ( {
				id: li.dataset.id,
				label: li.querySelector( '.nsol-picker__label' )?.textContent || '',
			} ) );
		}
		return this.valueInput.value
			? [ { id: this.valueInput.value, label: this.current.querySelector( '.nsol-picker__label' ).textContent } ]
			: [];
	}

	setState( items ) {
		if ( this.multiple ) {
			this.list.replaceChildren();
			items.forEach( ( item ) => this.choose( item, true ) );
		} else if ( items[ 0 ] ) {
			this.choose( items[ 0 ], true );
		} else {
			this.remove( null, true );
		}
	}

	selectedIds() {
		return this.multiple
			? Array.from( this.list.querySelectorAll( 'li' ) ).map( ( li ) => li.dataset.id )
			: [ this.valueInput.value ].filter( Boolean );
	}

	atMax() {
		return this.multiple && this.max > 0 && this.selectedIds().length >= this.max;
	}

	updateState() {
		this.search.disabled = this.atMax();
		this.search.placeholder = this.atMax()
			? __( 'Maximum reached', 'nsol-custom-fields' )
			: this.defaultPlaceholder;
	}

	async run( reset ) {
		if ( this.atMax() ) {
			return this.close();
		}
		if ( reset ) {
			this.page = 1;
			this.items = [];
			this.query = this.search.value.trim();
		}
		const token = ++this.token;
		let items = [];
		let more = false;

		if ( this.source === 'static' ) {
			const q = this.query.toLowerCase();
			items = this.choices.filter( ( c ) => c.label.toLowerCase().includes( q ) );
		} else {
			try {
				const res = await apiFetch( {
					path: addQueryArgs( '/nsol/v1/relation/search', { field: this.field, q: this.query, page: this.page } ),
				} );
				items = res.results;
				more = res.more;
			} catch ( e ) {
				if ( token === this.token ) {
					this.renderMessage( e.message || __( 'Search failed.', 'nsol-custom-fields' ) );
				}
				return;
			}
		}
		if ( token !== this.token ) {
			return; // A newer search superseded this one.
		}
		const taken = new Set( this.multiple ? this.selectedIds() : [] );
		this.items = this.items.concat( items.filter( ( i ) => ! taken.has( String( i.id ) ) ) );
		this.more = more;
		this.render();
	}

	renderMessage( text ) {
		this.results.replaceChildren();
		const li = document.createElement( 'li' );
		li.className = 'nsol-picker__empty';
		li.textContent = text;
		this.results.appendChild( li );
		this.open();
	}

	render() {
		this.results.replaceChildren();
		if ( this.items.length === 0 ) {
			return this.renderMessage( __( 'Nothing found.', 'nsol-custom-fields' ) );
		}
		this.items.forEach( ( item, i ) => {
			const li = document.createElement( 'li' );
			li.setAttribute( 'role', 'option' );
			li.id = `${ this.el.id || 'nsol-picker' }-opt-${ i }`;
			li.dataset.index = String( i );
			li.textContent = item.label;
			if ( item.sub ) {
				const sub = document.createElement( 'span' );
				sub.className = 'nsol-picker__sub';
				sub.textContent = item.sub;
				li.append( ' ', sub );
			}
			li.addEventListener( 'mousedown', ( e ) => {
				e.preventDefault();
				this.choose( item );
			} );
			this.results.appendChild( li );
		} );
		if ( this.more ) {
			const more = document.createElement( 'li' );
			more.className = 'nsol-picker__more';
			more.textContent = __( 'Load more…', 'nsol-custom-fields' );
			more.addEventListener( 'mousedown', ( e ) => {
				e.preventDefault();
				this.page += 1;
				this.run( false );
			} );
			this.results.appendChild( more );
		}
		this.active = -1;
		this.open();
	}

	open() {
		this.results.hidden = false;
		this.search.setAttribute( 'aria-expanded', 'true' );
	}

	close() {
		this.results.hidden = true;
		this.search.setAttribute( 'aria-expanded', 'false' );
		this.search.removeAttribute( 'aria-activedescendant' );
	}

	onKey( e ) {
		const options = Array.from( this.results.querySelectorAll( '[role="option"]' ) );
		if ( e.key === 'Escape' ) {
			this.close();
		} else if ( e.key === 'ArrowDown' || e.key === 'ArrowUp' ) {
			e.preventDefault();
			if ( this.results.hidden ) {
				this.run( true );
				return;
			}
			if ( options.length === 0 ) {
				return;
			}
			this.active = ( this.active + ( e.key === 'ArrowDown' ? 1 : -1 ) + options.length ) % options.length;
			options.forEach( ( o, i ) => o.classList.toggle( 'is-active', i === this.active ) );
			this.search.setAttribute( 'aria-activedescendant', options[ this.active ].id );
			options[ this.active ].scrollIntoView?.( { block: 'nearest' } );
		} else if ( e.key === 'Enter' ) {
			// Never submit the post form from the search box.
			e.preventDefault();
			const item = this.items[ this.active >= 0 ? this.active : 0 ];
			if ( ! this.results.hidden && item ) {
				this.choose( item );
			}
		}
	}

	choose( item, silent = false ) {
		const id = String( item.id );
		if ( this.multiple ) {
			if ( ( ! silent && this.atMax() ) || this.selectedIds().includes( id ) ) {
				return;
			}
			const li = document.createElement( 'li' );
			li.dataset.id = id;
			const label = document.createElement( 'span' );
			label.className = 'nsol-picker__label';
			label.textContent = item.label;
			const input = document.createElement( 'input' );
			input.type = 'hidden';
			input.name = `${ this.name }[]`;
			input.value = id;
			const btn = document.createElement( 'button' );
			btn.type = 'button';
			btn.className = 'nsol-picker__remove';
			btn.setAttribute( 'aria-label', `${ __( 'Remove', 'nsol-custom-fields' ) } ${ item.label }` );
			btn.textContent = '×';
			li.append( label, input, btn );
			this.list.appendChild( li );
			this.markSortable( li );
		} else {
			this.valueInput.value = id;
			this.current.querySelector( '.nsol-picker__label' ).textContent = item.label;
			this.current.hidden = false;
		}
		this.search.value = '';
		this.close();
		this.updateState();
		if ( ! silent ) {
			this.changed();
		}
	}

	remove( li, silent = false ) {
		if ( this.multiple ) {
			li?.remove();
		} else {
			this.valueInput.value = '';
			this.current.hidden = true;
		}
		this.updateState();
		if ( ! silent ) {
			this.changed();
		}
	}

	changed() {
		( this.valueInput || this.el ).dispatchEvent( new Event( 'change', { bubbles: true } ) );
		this.el.dispatchEvent( new CustomEvent( 'nsol:change', { bubbles: true } ) );
	}

	makeSortable() {
		this.list.querySelectorAll( 'li' ).forEach( ( li ) => this.markSortable( li ) );
		let dragging = null;
		this.list.addEventListener( 'dragover', ( e ) => {
			if ( ! dragging ) {
				return;
			}
			e.preventDefault();
			const target = e.target.closest( 'li' );
			if ( target && target !== dragging ) {
				const rect = target.getBoundingClientRect();
				const after = e.clientY > rect.top + rect.height / 2;
				this.list.insertBefore( dragging, after ? target.nextSibling : target );
			}
		} );
		this.list.addEventListener( 'dragstart', ( e ) => {
			dragging = e.target.closest( 'li' );
			e.dataTransfer.effectAllowed = 'move';
			e.dataTransfer.setData( 'text/plain', dragging?.dataset.id || '' );
		} );
		this.list.addEventListener( 'dragend', () => {
			dragging = null;
			this.changed();
		} );
	}

	markSortable( li ) {
		if ( this.sortable ) {
			li.draggable = true;
		}
	}
}
