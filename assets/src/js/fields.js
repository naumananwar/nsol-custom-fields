import { initConditions } from './fields/conditional';
import { initTabs } from './fields/tabs';
import { initAccordions } from './fields/accordion';
import { initMedia } from './fields/media';
import { initPickers } from './fields/picker';
import { initOembed } from './fields/oembed';
import { initMaps } from './fields/map';
import { initColor, initRange } from './fields/simple';
import { initRows } from './fields/rows';
import { initGalleries } from './fields/gallery';
import { initEditors, bindEditorEvents, teardown } from './fields/editors';

function init( root = document ) {
	initRows( root );
	initGalleries( root );
	initEditors( root );
	initMedia( root );
	initPickers( root );
	initOembed( root );
	initMaps( root );
	initColor( root );
	initRange( root );
	initTabs( root );
	initAccordions( root );
	// Conditional logic last: it reads the final DOM and drives tab visibility.
	initConditions( root );
}

bindEditorEvents();

// Rows created in the browser: set up everything inside them.
document.addEventListener( 'nsol:row-added', ( e ) => init( e.target ) );

// Menu items are added to the navigation editor by WordPress' own script; set their fields up as they appear.
function watchMenuEditor() {
	const menu = document.getElementById( 'menu-to-edit' );
	if ( menu && window.MutationObserver ) {
		new window.MutationObserver( ( mutations ) =>
			mutations.forEach( ( m ) => m.addedNodes.forEach( ( node ) => node.nodeType === 1 && init( node ) ) )
		).observe( menu, { childList: true } );
	}
}

/**
 * WooCommerce loads product variations by AJAX (and adds new ones the same way), then triggers these events on the
 * body. Variation fields are initialised from them. Nothing happens on pages that have no jQuery or no variations.
 */
function watchVariations() {
	const $ = window.jQuery;
	if ( ! $ ) {
		return;
	}
	$( document.body ).on( 'woocommerce_variations_loaded woocommerce_variations_added', () => {
		const panel = document.getElementById( 'variable_product_options' );
		if ( panel ) {
			init( panel );
		}
	} );
}

const start = () => {
	init();
	watchMenuEditor();
	watchVariations();
};

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', start );
} else {
	start();
}

// Other scripts (and later the repeater) can initialise fields added to the page.
window.nsolCfInit = init;
// Tear down editors inside a container that is about to be replaced (the block editor form does this).
window.nsolCfDestroy = teardown;
