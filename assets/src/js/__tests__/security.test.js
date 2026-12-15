/**
 * Static audit of the JavaScript source: every place that turns a string into HTML (an injection sink) is listed
 * here with the reason it is safe. A new sink fails this test until someone reviews it and adds it.
 */
const fs = require( 'fs' );
const path = require( 'path' );

const ROOT = path.join( __dirname, '..' );

function sources( dir = ROOT, out = [] ) {
	for ( const entry of fs.readdirSync( dir, { withFileTypes: true } ) ) {
		const full = path.join( dir, entry.name );
		if ( entry.isDirectory() ) {
			if ( entry.name !== '__tests__' ) {
				sources( full, out );
			}
		} else if ( entry.name.endsWith( '.js' ) ) {
			out.push( full );
		}
	}
	return out;
}

const SINKS = /dangerouslySetInnerHTML|innerHTML\s*=|outerHTML\s*=|insertAdjacentHTML|document\.write|\.html\(|\beval\(|new Function\(|setTimeout\(\s*['"`]|setInterval\(\s*['"`]/;

/** file (relative) => { count, why } */
const REVIEWED = {
	'blocks/FieldsForm.js': { count: 1, why: 'HTML produced by this plugin\'s own REST route (every value escaped by the field renderers) shown in the block editor' },
	'blocks/Preview.js': { count: 1, why: 'server-side render of the block\'s own template, as Gutenberg\'s ServerSideRender does; the template is theme code' },
	'fields/media.js': { count: 1, why: 'restores the DOM this module built itself (getState / setState), no outside string' },
	'fields/gallery.js': { count: 1, why: 'img.outerHTML of an <img> created with DOM APIs (attributes escaped by serialisation)' },
	'fields/rows.js': { count: 1, why: 'clones the plugin\'s own <template> markup (rendered and escaped by PHP) replacing a row token' },
};

describe( 'JavaScript injection sinks', () => {
	it( 'are limited to the ones that were reviewed', () => {
		const found = {};
		for ( const file of sources() ) {
			const rel = path.relative( ROOT, file ).split( path.sep ).join( '/' );
			const lines = fs.readFileSync( file, 'utf8' ).split( '\n' );
			lines.forEach( ( line ) => {
				if ( SINKS.test( line ) && ! line.trim().startsWith( '//' ) && ! line.trim().startsWith( '*' ) ) {
					found[ rel ] = ( found[ rel ] || 0 ) + 1;
				}
			} );
		}
		const unexpected = Object.keys( found ).filter( ( f ) => ! REVIEWED[ f ] || found[ f ] !== REVIEWED[ f ].count );
		expect( unexpected.map( ( f ) => `${ f }: ${ found[ f ] } sink(s), reviewed ${ REVIEWED[ f ]?.count ?? 0 }` ) ).toEqual( [] );
		const vanished = Object.keys( REVIEWED ).filter( ( f ) => ! found[ f ] );
		expect( vanished ).toEqual( [] ); // keep the list honest: a reviewed sink that no longer exists is removed here
	} );

	it( 'never builds a URL or script from the page address or from stored values with eval-like functions', () => {
		const offenders = [];
		for ( const file of sources() ) {
			const code = fs.readFileSync( file, 'utf8' );
			if ( /\blocation\.(href|search|hash)\s*=\s*[^;]*\+/.test( code ) ) {
				offenders.push( path.relative( ROOT, file ) );
			}
			if ( /document\.cookie|localStorage|sessionStorage/.test( code ) ) {
				offenders.push( `${ path.relative( ROOT, file ) } touches cookies or web storage` );
			}
		}
		expect( offenders ).toEqual( [] );
	} );

	it( 'does not load code or data from other origins', () => {
		const external = [];
		for ( const file of sources() ) {
			const code = fs.readFileSync( file, 'utf8' );
			if ( /https?:\/\/(?!www\.w3\.org|developer\.wordpress|wordpress\.org|example\.)[a-z0-9.-]+\.[a-z]{2,}\/[^'"` ]*\.(js|json)/i.test( code ) || /import\(\s*['"`]https?:/.test( code ) ) {
				external.push( path.relative( ROOT, file ) );
			}
		}
		expect( external ).toEqual( [] );
	} );
} );
