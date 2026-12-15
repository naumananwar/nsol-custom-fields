import { registerBlockType } from '@wordpress/blocks';
import { makeEdit, makeSave } from './blocks/Edit';

/**
 * Give every block defined by this plugin its editor behaviour. The blocks themselves (title, category, attributes,
 * supports) are registered by PHP; here only `edit` and `save` are attached.
 */
export function registerBlocks( config, register = registerBlockType ) {
	( config?.blocks || [] ).forEach( ( def ) => {
		register( def.name, { edit: makeEdit( def ), save: makeSave( def ) } );
	} );
}

registerBlocks( window.nsolCfBlocks );
