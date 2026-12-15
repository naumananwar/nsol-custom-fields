/**
 * WooCommerce loads product variations by AJAX and then triggers events on the body; fields.js must set up the
 * fields inside the variations panel when that happens (and not touch pages without it).
 */
describe( 'WooCommerce variation fields', () => {
	let handlers;

	const load = () => {
		jest.isolateModules( () => {
			require( '../../fields' );
		} );
	};

	beforeEach( () => {
		handlers = {};
		document.body.innerHTML = '';
		window.wp = { editor: { initialize: jest.fn(), remove: jest.fn() } };
		window.jQuery = jest.fn( () => ( {
			on: ( events, fn ) => events.split( ' ' ).forEach( ( e ) => ( handlers[ e ] = fn ) ),
		} ) );
		window.jQuery.fn = {}; // no colour picker, date picker ... on this page
	} );

	afterEach( () => {
		delete window.jQuery;
		delete window.wp;
	} );

	it( 'listens for both events WooCommerce uses', () => {
		load();
		expect( Object.keys( handlers ).sort() ).toEqual( [ 'woocommerce_variations_added', 'woocommerce_variations_loaded' ] );
	} );

	it( 'sets up the editors of variations that arrive after the page loaded', () => {
		load();
		expect( window.wp.editor.initialize ).not.toHaveBeenCalled();

		document.body.innerHTML = '<div id="variable_product_options"><textarea id="nsol_v_1" class="nsol-wysiwyg"></textarea></div>';
		handlers.woocommerce_variations_loaded();
		expect( window.wp.editor.initialize ).toHaveBeenCalledTimes( 1 );
		expect( window.wp.editor.initialize.mock.calls[ 0 ][ 0 ] ).toBe( 'nsol_v_1' );
	} );

	it( 'does not set an editor up twice when variations are added later', () => {
		load();
		document.body.innerHTML = '<div id="variable_product_options"><textarea id="nsol_v_2" class="nsol-wysiwyg"></textarea></div>';
		handlers.woocommerce_variations_loaded();
		handlers.woocommerce_variations_added();
		expect( window.wp.editor.initialize ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'does nothing when the variations panel is not on the page', () => {
		load();
		document.body.innerHTML = '<textarea id="elsewhere" class="nsol-wysiwyg"></textarea>';
		handlers.woocommerce_variations_loaded();
		expect( window.wp.editor.initialize ).not.toHaveBeenCalled();
	} );

	it( 'is safe without jQuery', () => {
		delete window.jQuery;
		expect( () => load() ).not.toThrow();
	} );
} );
