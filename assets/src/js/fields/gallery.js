import { __, sprintf } from '@wordpress/i18n';

/** Gallery field: multi-select from the Media Library, sortable, removable, with min/max. */
export function initGalleries( root = document ) {
	root.querySelectorAll( '.nsol-gallery' ).forEach( ( box ) => {
		if ( box.dataset.nsolInit ) {
			return;
		}
		box.dataset.nsolInit = '1';
		new Gallery( box );
	} );
}

class Gallery {
	constructor( box ) {
		this.box = box;
		this.list = box.querySelector( '.nsol-gallery__list' );
		this.name = box.dataset.name;
		this.max = parseInt( box.dataset.max || '0', 10 );
		this.min = parseInt( box.dataset.min || '0', 10 );
		this.prepend = box.dataset.insert === 'prepend';
		this.size = box.dataset.previewSize;
		this.addBtn = box.querySelector( '.nsol-gallery__add' );
		this.count = box.querySelector( '.nsol-gallery__count' );
		this.frame = null;
		this.dragging = null;

		this.addBtn.addEventListener( 'click', () => this.open() );
		this.list.addEventListener( 'click', ( e ) => {
			const btn = e.target.closest( '.nsol-gallery__remove' );
			if ( btn ) {
				btn.closest( 'li' ).remove();
				this.update();
			}
		} );
		this.bindSort();
		this.update();

		box._nsolWidget = {
			getState: () => this.items().map( ( li ) => ( { id: li.dataset.id, html: li.querySelector( 'img' )?.outerHTML || '' } ) ),
			setState: ( state ) => {
				this.list.replaceChildren();
				state.forEach( ( item ) => this.list.appendChild( this.makeItem( item.id, item.html ) ) );
				this.update();
			},
		};
	}

	items() {
		return Array.from( this.list.querySelectorAll( ':scope > li' ) );
	}

	ids() {
		return this.items().map( ( li ) => li.dataset.id );
	}

	room() {
		return this.max > 0 ? Math.max( 0, this.max - this.items().length ) : Infinity;
	}

	update() {
		const n = this.items().length;
		this.addBtn.disabled = this.room() === 0;
		const parts = [ sprintf( __( '%d selected', 'nsol-custom-fields' ), n ) ];
		if ( this.max > 0 ) {
			parts.push( sprintf( __( 'maximum %d', 'nsol-custom-fields' ), this.max ) );
		}
		if ( this.min > 0 && n < this.min ) {
			parts.push( sprintf( __( 'minimum %d', 'nsol-custom-fields' ), this.min ) );
		}
		this.count.textContent = parts.join( ', ' );
		this.box.dispatchEvent( new CustomEvent( 'nsol:change', { bubbles: true } ) );
	}

	makeItem( id, imgHtml ) {
		const li = document.createElement( 'li' );
		li.dataset.id = String( id );
		li.draggable = true;
		if ( imgHtml ) {
			const holder = document.createElement( 'div' );
			holder.innerHTML = imgHtml;
			const img = holder.querySelector( 'img' );
			if ( img ) {
				li.appendChild( img );
			}
		}
		const input = document.createElement( 'input' );
		input.type = 'hidden';
		input.name = `${ this.name }[]`;
		input.value = String( id );
		const btn = document.createElement( 'button' );
		btn.type = 'button';
		btn.className = 'nsol-gallery__remove';
		btn.setAttribute( 'aria-label', __( 'Remove image', 'nsol-custom-fields' ) );
		btn.textContent = '×';
		li.append( input, btn );
		return li;
	}

	open() {
		if ( ! window.wp?.media ) {
			return;
		}
		if ( ! this.frame ) {
			this.frame = window.wp.media( {
				title: this.box.dataset.title,
				button: { text: __( 'Add to gallery', 'nsol-custom-fields' ) },
				library: { type: 'image' },
				multiple: 'add',
			} );
			this.frame.on( 'select', () => {
				const selected = this.frame.state().get( 'selection' ).toJSON();
				this.addAttachments( selected );
			} );
		}
		this.frame.open();
	}

	addAttachments( attachments ) {
		const existing = new Set( this.ids() );
		let room = this.room();
		const fresh = [];
		attachments.forEach( ( a ) => {
			if ( room > 0 && ! existing.has( String( a.id ) ) ) {
				const url = a.sizes?.[ this.size ]?.url || a.sizes?.thumbnail?.url || a.url;
				const img = document.createElement( 'img' );
				img.src = url;
				img.alt = a.alt || '';
				fresh.push( this.makeItem( a.id, img.outerHTML ) );
				existing.add( String( a.id ) );
				room -= 1;
			}
		} );
		if ( this.prepend ) {
			fresh.reverse().forEach( ( li ) => this.list.prepend( li ) );
		} else {
			fresh.forEach( ( li ) => this.list.appendChild( li ) );
		}
		this.update();
	}

	bindSort() {
		this.list.addEventListener( 'dragstart', ( e ) => {
			this.dragging = e.target.closest( 'li' );
			if ( this.dragging ) {
				e.dataTransfer.effectAllowed = 'move';
				e.dataTransfer.setData( 'text/plain', this.dragging.dataset.id );
			}
		} );
		this.list.addEventListener( 'dragover', ( e ) => {
			if ( ! this.dragging ) {
				return;
			}
			e.preventDefault();
			const over = e.target.closest( 'li' );
			if ( over && over !== this.dragging ) {
				const rect = over.getBoundingClientRect();
				const after = e.clientX > rect.left + rect.width / 2 || e.clientY > rect.bottom;
				this.list.insertBefore( this.dragging, after ? over.nextSibling : over );
			}
		} );
		this.list.addEventListener( 'dragend', () => {
			if ( this.dragging ) {
				this.dragging = null;
				this.update();
			}
		} );
	}
}
