import { accessibilityProblems } from '../__utils__/a11y';

const dom = ( html ) => {
	const root = document.createElement( 'div' );
	root.innerHTML = html;
	document.body.appendChild( root );
	return root;
};
afterEach( () => {
	document.body.innerHTML = '';
} );

describe( 'the accessibility checker itself', () => {
	it( 'accepts labelled controls, named buttons, headed tables and a valued progress bar', () => {
		const root = dom( `
			<label for="a">Name</label><input id="a" />
			<label>Wrapped <input /></label>
			<input aria-label="Search" />
			<select id="s" aria-labelledby="t"></select><span id="t">Pick</span>
			<button>Save</button><button aria-label="Close"><span aria-hidden="true">x</span></button>
			<table><thead><tr><th scope="col">Title</th><th><span class="screen-reader-text">Actions</span></th></tr></thead></table>
			<div role="progressbar" aria-label="Import" aria-valuenow="5"></div>
			<img alt="" src="x.png" />` );
		expect( accessibilityProblems( root ) ).toEqual( [] );
	} );

	it( 'reports each kind of mistake', () => {
		const root = dom( `
			<input id="x" /><input id="x" />
			<label for="ghost">Ghost</label>
			<button><span aria-hidden="true">x</span></button>
			<a href="#"></a>
			<select aria-labelledby="missing"></select>
			<table><tr><td>cell</td></tr></table>
			<table><thead><tr><th></th></tr></thead></table>
			<div role="progressbar"></div>
			<img src="y.png" />
			<div tabindex="3"></div>` );
		const found = accessibilityProblems( root ).join( '\n' );
		expect( found ).toContain( 'form control has no label' );
		expect( found ).toContain( 'duplicate id "x"' );
		expect( found ).toContain( 'points at nothing' );
		expect( found ).toContain( 'button has no accessible name' );
		expect( found ).toContain( 'link has no accessible name' );
		expect( found ).toContain( 'refers to missing id "missing"' );
		expect( found ).toContain( 'table has no header cells' );
		expect( found ).toContain( 'empty column header' );
		expect( found ).toContain( 'progressbar has no aria-valuenow' );
		expect( found ).toContain( 'image has no alt attribute' );
		expect( found ).toContain( 'positive tabindex' );
	} );

	it( 'ignores hidden inputs and anything hidden from assistive technology', () => {
		const root = dom( '<input type="hidden" name="n" /><div hidden><input /></div><div aria-hidden="true"><button></button></div>' );
		expect( accessibilityProblems( root ) ).toEqual( [] );
	} );
} );
