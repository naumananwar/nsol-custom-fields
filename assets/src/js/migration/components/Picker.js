import { useState, useId } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

/**
 * Choose "all" or a selection from a list. `value` is null for all, or the list of chosen ids.
 */
export default function Picker( { label, items, value, onChange, emptyText } ) {
	const [ search, setSearch ] = useState( '' );
	const name = useId();
	const all = value === null || value === undefined;
	const term = search.trim().toLowerCase();
	const shown = term ? items.filter( ( i ) => `${ i.title } ${ i.id } ${ i.sub || '' }`.toLowerCase().includes( term ) ) : items;

	if ( ! items.length ) {
		return (
			<fieldset className="nsol-picker">
				<legend>{ label }</legend>
				<p className="nsol-muted">{ emptyText || __( 'Nothing to import.', 'nsol-custom-fields' ) }</p>
			</fieldset>
		);
	}
	const chosen = all ? [] : value;
	const toggle = ( id ) => onChange( chosen.includes( id ) ? chosen.filter( ( x ) => x !== id ) : [ ...chosen, id ] );

	return (
		<fieldset className="nsol-picker">
			<legend>{ label }</legend>
			<p>
				<label>
					<input type="radio" name={ name } checked={ all } onChange={ () => onChange( null ) } />{ ' ' }
					{ sprintf( /* translators: %d: number of items */ __( 'All (%d)', 'nsol-custom-fields' ), items.length ) }
				</label>{ ' ' }
				<label>
					<input type="radio" name={ name } checked={ ! all } onChange={ () => onChange( [] ) } />{ ' ' }
					{ __( 'Only the ones I pick', 'nsol-custom-fields' ) }
				</label>
			</p>
			{ ! all && (
				<>
					<p>
						<label className="screen-reader-text" htmlFor={ `${ name }-search` }>{ __( 'Search', 'nsol-custom-fields' ) }</label>
						<input id={ `${ name }-search` } type="search" value={ search } placeholder={ __( 'Search…', 'nsol-custom-fields' ) } onChange={ ( e ) => setSearch( e.target.value ) } />{ ' ' }
						<button type="button" className="button-link" onClick={ () => onChange( shown.map( ( i ) => i.id ) ) }>{ __( 'Select shown', 'nsol-custom-fields' ) }</button>{ ' ' }
						<button type="button" className="button-link" onClick={ () => onChange( [] ) }>{ __( 'Clear', 'nsol-custom-fields' ) }</button>
					</p>
					<ul className="nsol-checklist">
						{ shown.map( ( item ) => (
							<li key={ item.id }>
								<label>
									<input type="checkbox" checked={ chosen.includes( item.id ) } onChange={ () => toggle( item.id ) } /> { item.title }
									{ item.sub ? <span className="nsol-muted"> { item.sub }</span> : null }
								</label>
							</li>
						) ) }
					</ul>
					<p className="nsol-muted" role="status">{ sprintf( /* translators: %d: number chosen */ __( '%d selected', 'nsol-custom-fields' ), chosen.length ) }</p>
				</>
			) }
		</fieldset>
	);
}
