import { DASHICONS } from '../util';

/** One setting of a definition, rendered from its schema entry. */
export default function FieldInput( { field, value, onChange, idPrefix } ) {
	const id = `${ idPrefix }-${ field.name }`;
	const hint = field.instructions ? <p className="description" id={ `${ id }-hint` }>{ field.instructions }</p> : null;
	const describedBy = field.instructions ? `${ id }-hint` : undefined;

	switch ( field.kind ) {
		case 'checkbox':
			return (
				<div className="nsol-setting">
					<label>
						<input type="checkbox" id={ id } checked={ !! value } aria-describedby={ describedBy } onChange={ ( e ) => onChange( e.target.checked ) } />{ ' ' }
						{ field.label }
					</label>
					{ hint }
				</div>
			);

		case 'textarea':
			return (
				<div className="nsol-setting">
					<label htmlFor={ id }>{ field.label }</label>
					<textarea id={ id } rows={ 3 } value={ value ?? '' } aria-describedby={ describedBy } onChange={ ( e ) => onChange( e.target.value ) } />
					{ hint }
				</div>
			);

		case 'number':
			return (
				<div className="nsol-setting">
					<label htmlFor={ id }>{ field.label }</label>
					<input id={ id } type="number" value={ value ?? '' } aria-describedby={ describedBy } onChange={ ( e ) => onChange( e.target.value === '' ? '' : parseInt( e.target.value, 10 ) ) } />
					{ hint }
				</div>
			);

		case 'select':
			return (
				<div className="nsol-setting">
					<label htmlFor={ id }>{ field.label }</label>
					<select id={ id } value={ value ?? '' } aria-describedby={ describedBy } onChange={ ( e ) => onChange( e.target.value ) }>
						{ Object.entries( field.choices || {} ).map( ( [ v, l ] ) => (
							<option key={ v } value={ v }>
								{ l }
							</option>
						) ) }
					</select>
					{ hint }
				</div>
			);

		case 'multiselect': {
			const picked = Array.isArray( value ) ? value : [];
			const entries = Object.entries( field.choices || {} );
			return (
				<div className="nsol-setting">
					<span className="nsol-setting__label" id={ `${ id }-label` }>{ field.label }</span>
					<div className="nsol-multiselect" role="group" aria-labelledby={ `${ id }-label` }>
						{ entries.length === 0 && <span className="nsol-muted">—</span> }
						{ entries.map( ( [ v, l ] ) => (
							<label key={ v }>
								<input type="checkbox" checked={ picked.includes( v ) } onChange={ ( e ) => onChange( e.target.checked ? [ ...picked, v ] : picked.filter( ( x ) => x !== v ) ) } />{ ' ' }
								{ l }
							</label>
						) ) }
					</div>
					{ hint }
				</div>
			);
		}

		case 'labels': {
			const current = value && typeof value === 'object' ? value : {};
			return (
				<div className="nsol-setting">
					<span className="nsol-setting__label">{ field.label }</span>
					{ hint }
					<div className="nsol-labels-grid">
						{ Object.keys( field.choices || {} ).map( ( key ) => (
							<label key={ key } htmlFor={ `${ id }-${ key }` }>
								<code>{ key }</code>
								<input
									id={ `${ id }-${ key }` }
									type="text"
									value={ current[ key ] ?? '' }
									onChange={ ( e ) => {
										const next = { ...current, [ key ]: e.target.value };
										if ( e.target.value === '' ) {
											delete next[ key ];
										}
										onChange( next );
									} }
								/>
							</label>
						) ) }
					</div>
				</div>
			);
		}

		default: {
			// text, slug, icon, csv
			const listId = field.kind === 'icon' ? `${ id }-icons` : field.suggestions ? `${ id }-suggestions` : undefined;
			return (
				<div className="nsol-setting">
					<label htmlFor={ id }>
						{ field.label }
						{ field.required ? <span className="nsol-required"> *</span> : null }
					</label>
					<input
						id={ id }
						type="text"
						list={ listId }
						value={ value ?? '' }
						placeholder={ field.placeholder }
						maxLength={ field.max && field.max < 5000 ? field.max : undefined }
						aria-describedby={ describedBy }
						aria-required={ field.required ? 'true' : undefined }
						onChange={ ( e ) => onChange( field.kind === 'slug' ? e.target.value.toLowerCase() : e.target.value ) }
					/>
					{ field.kind === 'icon' && (
						<datalist id={ listId }>
							{ DASHICONS.map( ( icon ) => (
								<option key={ icon } value={ field.name === 'icon' ? icon : `dashicons-${ icon }` } />
							) ) }
						</datalist>
					) }
					{ field.suggestions && (
						<datalist id={ listId }>
							{ Object.entries( field.suggestions ).map( ( [ v, l ] ) => (
								<option key={ v } value={ v }>
									{ l }
								</option>
							) ) }
						</datalist>
					) }
					{ hint }
				</div>
			);
		}
	}
}
