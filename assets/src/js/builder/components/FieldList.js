import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import FieldRow from './FieldRow';
import { useDragSort } from '../useDragSort';
import { newField, duplicateField, moveItem, replaceAt, removeAt } from '../util';

export default function FieldList( { fields, types, onChange } ) {
	const [ openKey, setOpenKey ] = useState( null );
	const move = ( from, to ) => onChange( moveItem( fields, from, to ) );
	const { handleProps, rowProps, overIndex } = useDragSort( move );

	const add = () => {
		const text = types.find( ( t ) => t.type === 'text' ) || types[ 0 ];
		const field = newField( text );
		onChange( [ ...fields, field ] );
		setOpenKey( field.key );
	};

	return (
		<div className="nsol-fields">
			{ fields.length === 0 ? (
				<div className="nsol-empty">
					<p>{ __( 'No fields yet. Add your first field below.', 'nsol-custom-fields' ) }</p>
				</div>
			) : (
				<>
					<div className="nsol-fields__head" aria-hidden="true">
						<span className="nsol-fields__head-order">#</span>
						<span className="nsol-fields__head-icon" />
						<span className="nsol-fields__head-cols">
							<span>{ __( 'Label', 'nsol-custom-fields' ) }</span>
							<span>{ __( 'Name', 'nsol-custom-fields' ) }</span>
							<span>{ __( 'Type', 'nsol-custom-fields' ) }</span>
						</span>
						<span className="nsol-fields__head-actions" />
					</div>
					<ul className="nsol-field-list">
						{ fields.map( ( field, i ) => (
							<FieldRow
								key={ field.key }
								field={ field }
								index={ i }
								count={ fields.length }
								types={ types }
								siblings={ fields.filter( ( f ) => f.key !== field.key ) }
								open={ openKey === field.key }
								onToggle={ () => setOpenKey( openKey === field.key ? null : field.key ) }
								onChange={ ( next ) => onChange( replaceAt( fields, i, next ) ) }
								onDuplicate={ () => {
									const copy = duplicateField( field, fields );
									const next = fields.slice();
									next.splice( i + 1, 0, copy );
									onChange( next );
									setOpenKey( copy.key );
								} }
								onDelete={ () => {
									// eslint-disable-next-line no-alert
									if ( window.confirm( __( 'Delete this field? Values already saved on posts are kept.', 'nsol-custom-fields' ) ) ) {
										onChange( removeAt( fields, i ) );
									}
								} }
								onMove={ move }
								dragHandleProps={ handleProps( i ) }
								rowProps={ rowProps( i ) }
								isDropTarget={ overIndex === i }
							/>
						) ) }
					</ul>
				</>
			) }
			<button type="button" className="button button-primary nsol-btn-add" onClick={ add }>
				{ __( '+ Add Field', 'nsol-custom-fields' ) }
			</button>
		</div>
	);
}
