import { __ } from '@wordpress/i18n';
import { useSelect } from '@wordpress/data';
import { InspectorControls, BlockControls, InnerBlocks, useBlockProps } from '@wordpress/block-editor';
import { PanelBody, ToolbarGroup, ToolbarButton } from '@wordpress/components';
import FieldsForm from './FieldsForm';
import Preview from './Preview';

/** Edit component shared by every plugin block; `def` comes from the server (window.nsolCfBlocks). */
export function makeEdit( def ) {
	return function Edit( { attributes, setAttributes, isSelected } ) {
		const postId = useSelect( ( select ) => select( 'core/editor' )?.getCurrentPostId?.() || 0, [] );
		const mode = attributes.mode || def.mode;
		// "auto": fields appear in the block while it is selected, the preview otherwise.
		const inline = mode === 'edit' || ( mode === 'auto' && isSelected );
		const blockProps = useBlockProps( { className: 'nsol-block' } );

		const form = (
			<FieldsForm name={ def.name } data={ attributes.data } postId={ postId } onData={ ( data ) => setAttributes( { data } ) } />
		);

		return (
			<>
				<BlockControls>
					<ToolbarGroup>
						<ToolbarButton
							icon={ inline ? 'visibility' : 'edit' }
							label={ inline ? __( 'Show preview', 'nsol-custom-fields' ) : __( 'Edit fields', 'nsol-custom-fields' ) }
							onClick={ () => setAttributes( { mode: inline ? 'preview' : 'edit' } ) }
						/>
					</ToolbarGroup>
				</BlockControls>

				<InspectorControls>
					<PanelBody title={ def.title } initialOpen>
						{ inline ? <p className="description">{ __( 'The fields are shown in the block.', 'nsol-custom-fields' ) }</p> : form }
					</PanelBody>
				</InspectorControls>

				<div { ...blockProps }>
					{ inline ? form : <Preview name={ def.name } attributes={ attributes } postId={ postId } /> }
					{ def.jsx && (
						<div className="nsol-block-inner">
							<InnerBlocks allowedBlocks={ def.allowedBlocks || undefined } />
						</div>
					) }
				</div>
			</>
		);
	};
}

export function makeSave( def ) {
	return function Save() {
		return def.jsx ? <InnerBlocks.Content /> : null;
	};
}
