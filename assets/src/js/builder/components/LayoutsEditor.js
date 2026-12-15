import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import FieldList from './FieldList';
import { useDragSort } from '../useDragSort';
import { newLayout, duplicateLayout, slugify, moveItem, replaceAt, removeAt } from '../util';

/** Layouts of a flexible content field: each has its own settings and its own list of fields. */
export default function LayoutsEditor( { layouts, types, onChange, idPrefix } ) {
	const [ openKey, setOpenKey ] = useState( null );
	const move = ( from, to ) => onChange( moveItem( layouts, from, to ) );
	const { handleProps, rowProps, overIndex } = useDragSort( move );

	const add = () => {
		const layout = newLayout();
		onChange( [ ...layouts, layout ] );
		setOpenKey( layout.key );
	};

	return (
		<div className="nsol-nested nsol-layouts-editor">
			<h4>
				<span className="dashicons dashicons-layout" aria-hidden="true" />
				{ __( 'Layouts', 'nsol-custom-fields' ) }
			</h4>
			{ layouts.length === 0 && (
				<p className="nsol-empty">{ __( 'No layouts yet. Each layout is a kind of block editors can add, such as "Hero" or "Two columns".', 'nsol-custom-fields' ) }</p>
			) }
			<div className="nsol-layouts">
				{ layouts.map( ( layout, i ) => {
					const open = openKey === layout.key;
					const set = ( patch ) => onChange( replaceAt( layouts, i, { ...layout, ...patch } ) );
					const id = `${ idPrefix }-layout-${ layout.key }`;
					const setLabel = ( label ) => {
						const follow = layout._isNew && ( layout.name === '' || layout.name === slugify( layout.label ) );
						set( follow ? { label, name: slugify( label ) } : { label } );
					};
					return (
						<div key={ layout.key } className={ `nsol-layout${ overIndex === i ? ' is-drop-target' : '' }` } { ...rowProps( i ) }>
							<div className="nsol-layout__header">
								<span className="nsol-handle dashicons dashicons-move" role="img" aria-label={ __( 'Drag to reorder', 'nsol-custom-fields' ) } { ...handleProps( i ) } />
								<button type="button" className="nsol-layout__title" aria-expanded={ open } onClick={ () => setOpenKey( open ? null : layout.key ) }>
									<strong>{ layout.label || __( '(untitled layout)', 'nsol-custom-fields' ) }</strong>
									<code>{ layout.name }</code>
									<span className="nsol-muted">
										{ ( layout.sub_fields || [] ).length } { __( 'fields', 'nsol-custom-fields' ) }
									</span>
								</button>
								<span className="nsol-field-row__actions">
									<button type="button" className="button-link" disabled={ i === 0 } onClick={ () => move( i, i - 1 ) } aria-label={ __( 'Move layout up', 'nsol-custom-fields' ) }>↑</button>
									<button type="button" className="button-link" disabled={ i === layouts.length - 1 } onClick={ () => move( i, i + 1 ) } aria-label={ __( 'Move layout down', 'nsol-custom-fields' ) }>↓</button>
									<button
										type="button"
										className="button-link"
										onClick={ () => {
											const copy = duplicateLayout( layout, layouts );
											const next = layouts.slice();
											next.splice( i + 1, 0, copy );
											onChange( next );
											setOpenKey( copy.key );
										} }
									>
										{ __( 'Duplicate', 'nsol-custom-fields' ) }
									</button>
									<button
										type="button"
										className="button-link button-link-delete"
										onClick={ () => {
											// eslint-disable-next-line no-alert
											if ( ( layout.sub_fields || [] ).length === 0 || window.confirm( __( 'Delete this layout and its fields? Values already saved on posts are kept.', 'nsol-custom-fields' ) ) ) {
												onChange( removeAt( layouts, i ) );
											}
										} }
									>
										{ __( 'Delete', 'nsol-custom-fields' ) }
									</button>
								</span>
							</div>
							{ open && (
								<div className="nsol-layout__body">
									<div className="nsol-layout__grid">
									<div className="nsol-setting">
										<label htmlFor={ `${ id }-label` }>{ __( 'Layout label', 'nsol-custom-fields' ) }</label>
										<input id={ `${ id }-label` } type="text" value={ layout.label } onChange={ ( e ) => setLabel( e.target.value ) } />
									</div>
									<div className="nsol-setting">
										<label htmlFor={ `${ id }-name` }>{ __( 'Layout name', 'nsol-custom-fields' ) }</label>
										<input id={ `${ id }-name` } type="text" value={ layout.name } onChange={ ( e ) => set( { name: e.target.value } ) } />
										<p className="description">{ __( 'Stored with the content and used in code to choose a template.', 'nsol-custom-fields' ) }</p>
									</div>
									<div className="nsol-setting">
										<label htmlFor={ `${ id }-display` }>{ __( 'Display', 'nsol-custom-fields' ) }</label>
										<select id={ `${ id }-display` } value={ layout.display || 'block' } onChange={ ( e ) => set( { display: e.target.value } ) }>
											<option value="block">{ __( 'Block', 'nsol-custom-fields' ) }</option>
											<option value="table">{ __( 'Table', 'nsol-custom-fields' ) }</option>
											<option value="row">{ __( 'Row', 'nsol-custom-fields' ) }</option>
										</select>
									</div>
									<div className="nsol-setting">
										<label htmlFor={ `${ id }-min` }>{ __( 'Minimum uses', 'nsol-custom-fields' ) }</label>
										<input id={ `${ id }-min` } type="number" min="0" value={ layout.min ?? '' } onChange={ ( e ) => set( { min: e.target.value } ) } />
									</div>
									<div className="nsol-setting">
										<label htmlFor={ `${ id }-max` }>{ __( 'Maximum uses', 'nsol-custom-fields' ) }</label>
										<input id={ `${ id }-max` } type="number" min="0" value={ layout.max ?? '' } onChange={ ( e ) => set( { max: e.target.value } ) } />
									</div>
									</div>
									<div>
										<h5>{ __( 'Fields in this layout', 'nsol-custom-fields' ) }</h5>
										<FieldList fields={ layout.sub_fields || [] } types={ types } onChange={ ( sub_fields ) => set( { sub_fields } ) } />
									</div>
								</div>
							) }
						</div>
					);
				} ) }
			</div>
			<p>
				<button type="button" className="button" onClick={ add }>
					{ __( '+ Add Layout', 'nsol-custom-fields' ) }
				</button>
			</p>
		</div>
	);
}
