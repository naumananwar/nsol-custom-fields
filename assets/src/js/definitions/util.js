/** Lowercase letters, digits and the given separator; used to derive identifiers from labels. */
export function identifierFrom( text, { separator = '_', max = 0 } = {} ) {
	let out = String( text )
		.normalize( 'NFKD' )
		.replace( /[̀-ͯ]/g, '' )
		.toLowerCase()
		.replace( /[^a-z0-9]+/g, separator )
		.replace( new RegExp( `^${ separator }+|${ separator }+$`, 'g' ), '' );
	if ( max > 0 ) {
		out = out.slice( 0, max ).replace( new RegExp( `${ separator }+$` ), '' );
	}
	return out;
}

/** Which setting an identifier is derived from, per kind of definition. */
export const IDENTIFIER_SOURCE = {
	'post-types': { from: 'plural', separator: '_' },
	taxonomies: { from: 'plural', separator: '_' },
	'options-pages': { from: 'page_title', separator: '-' },
	blocks: { from: 'title', separator: '-' },
};

/** A new definition holding the kind's defaults. */
export function blankDefinition( kind ) {
	return { ...JSON.parse( JSON.stringify( kind.defaults ) ), active: true };
}

/** Whether a field should be shown given the current values (the `show_if` rule of the schema). */
export function isFieldVisible( field, values ) {
	if ( ! field.show_if ) {
		return true;
	}
	return field.show_if.in.includes( values[ field.show_if.field ] );
}

/** Dashicons offered as suggestions for icon settings. */
export const DASHICONS = [
	'admin-post', 'admin-page', 'admin-media', 'admin-links', 'admin-comments', 'admin-appearance', 'admin-plugins', 'admin-users',
	'admin-tools', 'admin-settings', 'admin-site', 'admin-generic', 'admin-home', 'admin-customizer', 'book', 'book-alt', 'calendar',
	'calendar-alt', 'camera', 'carrot', 'cart', 'category', 'clipboard', 'cloud', 'dashboard', 'database', 'email', 'excerpt-view',
	'format-aside', 'format-gallery', 'format-image', 'format-quote', 'format-video', 'groups', 'heart', 'id', 'images-alt2',
	'location', 'media-document', 'megaphone', 'microphone', 'money', 'palmtree', 'pets', 'portfolio', 'products', 'star-filled',
	'store', 'tag', 'testimonial', 'text-page', 'thumbs-up', 'tickets-alt', 'video-alt3', 'welcome-learn-more', 'block-default',
];
