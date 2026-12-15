import { __ } from '@wordpress/i18n';
import { Switch } from './ui';

/** Renders a field type's settings from its schema (text, textarea, number, checkbox, select). */
export default function SchemaFields( { schema, field, onChange, idPrefix } ) {
	return (
		<>
			{ schema.map( ( entry ) => {
				const id = `${ idPrefix }-${ entry.name }`;
				const value = field[ entry.name ] ?? entry.default ?? '';
				let control;

				if ( entry.kind === 'checkbox' ) {
					control = <Switch id={ id } checked={ !! value } onChange={ ( checked ) => onChange( entry.name, checked ) } label={ entry.label } />;
				} else if ( entry.kind === 'multiselect' ) {
					const picked = Array.isArray( value ) ? value : [];
					const entries = Object.entries( entry.choices || {} );
					control = (
						<div className="nsol-multiselect" id={ id } role="group" aria-label={ entry.label }>
							{ entries.length === 0 && <span className="nsol-muted">—</span> }
							{ entries.map( ( [ v, l ] ) => (
								<label key={ v }>
									<input
										type="checkbox"
										checked={ picked.includes( v ) }
										onChange={ ( e ) => onChange( entry.name, e.target.checked ? [ ...picked, v ] : picked.filter( ( x ) => x !== v ) ) }
									/>{ ' ' }
									{ l }
								</label>
							) ) }
						</div>
					);
				} else if ( entry.kind === 'subfield' ) {
					control = (
						<select id={ id } value={ value } onChange={ ( e ) => onChange( entry.name, e.target.value ) }>
							<option value="">{ __( 'Automatic (first text field)', 'nsol-custom-fields' ) }</option>
							{ ( field.sub_fields || [] ).map( ( sf ) => (
								<option key={ sf.key } value={ sf.key }>
									{ sf.label || sf.name }
								</option>
							) ) }
						</select>
					);
				} else if ( entry.kind === 'select' ) {
					control = (
						<select id={ id } value={ value } onChange={ ( e ) => onChange( entry.name, e.target.value ) }>
							{ Object.entries( entry.choices || {} ).map( ( [ v, l ] ) => (
								<option key={ v } value={ v }>
									{ l }
								</option>
							) ) }
						</select>
					);
				} else if ( entry.kind === 'textarea' || entry.kind === 'html' ) {
					control = (
						<textarea id={ id } rows={ 3 } value={ value } onChange={ ( e ) => onChange( entry.name, e.target.value ) } />
					);
				} else {
					control = (
						<input
							id={ id }
							type={ entry.kind === 'number' ? 'number' : 'text' }
							min={ entry.min }
							max={ entry.max }
							value={ value }
							onChange={ ( e ) => onChange( entry.name, e.target.value ) }
						/>
					);
				}

				return (
					<div className={ `nsol-setting${ [ 'textarea', 'html', 'multiselect' ].includes( entry.kind ) ? ' nsol-span-2' : '' }` } key={ entry.name }>
						{ entry.kind !== 'checkbox' && <label htmlFor={ id }>{ entry.label }</label> }
						{ control }
						{ entry.instructions && <p className="description">{ entry.instructions }</p> }
					</div>
				);
			} ) }
		</>
	);
}
