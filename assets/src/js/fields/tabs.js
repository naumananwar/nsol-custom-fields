/**
 * Tab fields. A tab marker starts a tab; the fields after it belong to it until the next tab.
 * A tab with "endpoint" starts a new, separate group of tabs.
 */
export function initTabs( root = document ) {
	root.querySelectorAll( '.nsol-cf-fields' ).forEach( ( container ) => {
		if ( container.dataset.nsolTabs ) {
			return;
		}
		const children = Array.from( container.querySelectorAll( ':scope > .nsol-cf-field[data-key]' ) );
		if ( ! children.some( ( c ) => c.dataset.type === 'tab' ) ) {
			return;
		}
		container.dataset.nsolTabs = '1';

		// Build groups: [{ bar, tabs: [{ marker, label, panel: [wrappers] }] }]
		const groups = [];
		let group = null;
		let tab = null;
		children.forEach( ( el ) => {
			if ( el.dataset.type === 'tab' ) {
				if ( ! group || el.dataset.endpoint === '1' ) {
					group = { tabs: [], placement: el.dataset.placement || 'top' };
					groups.push( group );
				}
				tab = { marker: el, label: el.dataset.label || '', panel: [] };
				group.tabs.push( tab );
				el.classList.add( 'nsol-cf-tab-marker-wrap' );
			} else if ( tab ) {
				tab.panel.push( el );
			}
		} );

		// Left-aligned tabs: the container makes room on the left and each vertical tab bar sits beside its own fields.
		const side = groups.some( ( g ) => g.placement === 'left' );
		if ( side ) {
			container.classList.add( 'nsol-cf-has-side-tabs' );
		}

		let uid = 0;
		groups.forEach( ( g, gi ) => {
			g.active = 0;
			const bar = document.createElement( 'div' );
			bar.className = `nsol-cf-tabs is-${ g.placement }`;
			const list = document.createElement( 'ul' );
			list.setAttribute( 'role', 'tablist' );
			list.setAttribute( 'aria-orientation', g.placement === 'left' ? 'vertical' : 'horizontal' );
			bar.appendChild( list );
			container.insertBefore( bar, g.tabs[ 0 ].marker );
			g.bar = bar;

			g.tabs.forEach( ( t, ti ) => {
				const li = document.createElement( 'li' );
				const btn = document.createElement( 'button' );
				btn.type = 'button';
				btn.setAttribute( 'role', 'tab' );
				btn.id = `nsol-cf-tab-${ gi }-${ ti }-${ ++uid }`;
				btn.textContent = t.label;
				btn.addEventListener( 'click', () => {
					g.active = ti;
					render();
				} );
				btn.addEventListener( 'keydown', ( e ) => {
					const visibleIdx = g.tabs.map( ( x, i ) => i ).filter( ( i ) => ! g.tabs[ i ].hidden );
					const pos = visibleIdx.indexOf( ti );
					let target = null;
					if ( e.key === 'ArrowRight' || e.key === 'ArrowDown' ) {
						target = visibleIdx[ ( pos + 1 ) % visibleIdx.length ];
					} else if ( e.key === 'ArrowLeft' || e.key === 'ArrowUp' ) {
						target = visibleIdx[ ( pos - 1 + visibleIdx.length ) % visibleIdx.length ];
					}
					if ( target !== null ) {
						e.preventDefault();
						g.active = target;
						render();
						g.tabs[ target ].button.focus();
					}
				} );
				li.appendChild( btn );
				list.appendChild( li );
				t.button = btn;
				t.li = li;
			} );
		} );

		function render() {
			groups.forEach( ( g ) => {
				// Tabs hidden by conditional logic disappear; make sure an active, visible tab remains.
				g.tabs.forEach( ( t ) => {
					t.hidden = t.marker.classList.contains( 'nsol-cf-hidden' );
					t.li.hidden = t.hidden;
				} );
				if ( g.tabs[ g.active ]?.hidden ) {
					const firstVisible = g.tabs.findIndex( ( t ) => ! t.hidden );
					g.active = firstVisible === -1 ? 0 : firstVisible;
				}
				g.bar.hidden = g.tabs.every( ( t ) => t.hidden );
				g.tabs.forEach( ( t, i ) => {
					const on = i === g.active;
					t.button.setAttribute( 'aria-selected', on ? 'true' : 'false' );
					t.button.tabIndex = on ? 0 : -1;
					t.li.classList.toggle( 'is-active', on );
					t.panel.forEach( ( el ) => el.classList.toggle( 'nsol-cf-tab-inactive', ! on ) );
				} );
			} );
			placeSideBars();
		}

		/** Put each left-aligned bar next to the first field of its active tab, and keep the container tall enough. */
		function placeSideBars() {
			if ( ! side ) {
				return;
			}
			let bottom = 0;
			groups.forEach( ( g ) => {
				if ( g.placement !== 'left' ) {
					return;
				}
				const first = ( g.tabs[ g.active ]?.panel || [] ).find( ( el ) => ! el.classList.contains( 'nsol-cf-hidden' ) );
				const top = first ? first.offsetTop : g.bar.offsetTop;
				g.bar.style.top = `${ top }px`;
				bottom = Math.max( bottom, top + g.bar.offsetHeight );
			} );
			container.style.minHeight = bottom ? `${ bottom }px` : '';
		}

		container.addEventListener( 'nsol:visibility', render );
		if ( side ) {
			window.addEventListener( 'resize', placeSideBars );
		}
		render();
	} );
}
