import { __ } from '@wordpress/i18n';
import { replaceAt, removeAt } from '../util';

export const LOGIC_OPERATORS = () => [
	{ value: '==empty', label: __( 'has no value', 'nsol-custom-fields' ), needsValue: false },
	{ value: '!=empty', label: __( 'has any value', 'nsol-custom-fields' ), needsValue: false },
	{ value: '==', label: __( 'value is equal to', 'nsol-custom-fields' ), needsValue: true },
	{ value: '!=', label: __( 'value is not equal to', 'nsol-custom-fields' ), needsValue: true },
	{ value: '==contains', label: __( 'value contains', 'nsol-custom-fields' ), needsValue: true },
	{ value: '==pattern', label: __( 'value matches pattern', 'nsol-custom-fields' ), needsValue: true },
];

/**
 * Conditional logic for one field: OR of AND groups of {field, operator, value}.
 * `siblings` are the other fields at the same level (only those can be referenced).
 */
export default function ConditionalEditor( { logic, siblings, types, onChange, idPrefix } ) {
	const ops = LOGIC_OPERATORS();
	const enabled = logic.length > 0;
	const candidates = siblings.filter( ( f ) => types.find( ( t ) => t.type === f.type )?.supports?.logic_source !== false );
	const blank = () => ( { field: candidates[ 0 ]?.key || '', operator: '==', value: '' } );

	if ( candidates.length === 0 ) {
		return (
			<p className="description">
				{ __( 'Add another field to this group to use conditional logic.', 'nsol-custom-fields' ) }
			</p>
		);
	}

	return (
		<fieldset className="nsol-conditional">
			<legend>{ __( 'Conditional logic', 'nsol-custom-fields' ) }</legend>
			<label>
				<input
					type="checkbox"
					checked={ enabled }
					onChange={ ( e ) => onChange( e.target.checked ? [ [ blank() ] ] : [] ) }
				/>{ ' ' }
				{ __( 'Show this field only if…', 'nsol-custom-fields' ) }
			</label>

			{ enabled && (
				<div className="nsol-conditional__groups">
					{ logic.map( ( rules, gi ) => (
						<div className="nsol-rule-group" key={ gi }>
							{ gi > 0 && <div className="nsol-or">{ __( 'or', 'nsol-custom-fields' ) }</div> }
							{ rules.map( ( rule, ri ) => {
								const op = ops.find( ( o ) => o.value === rule.operator ) || ops[ 0 ];
								const set = ( patch ) => onChange( replaceAt( logic, gi, replaceAt( rules, ri, { ...rule, ...patch } ) ) );
								return (
									<div key={ ri }>
										{ ri > 0 && <div className="nsol-and">{ __( 'and', 'nsol-custom-fields' ) }</div> }
										<div className="nsol-rule">
											<select
												id={ `${ idPrefix }-lf-${ gi }-${ ri }` }
												aria-label={ __( 'Field', 'nsol-custom-fields' ) }
												value={ rule.field }
												onChange={ ( e ) => set( { field: e.target.value } ) }
											>
												{ ! candidates.some( ( c ) => c.key === rule.field ) && (
													<option value={ rule.field }>{ __( '(missing field)', 'nsol-custom-fields' ) }</option>
												) }
												{ candidates.map( ( c ) => (
													<option key={ c.key } value={ c.key }>
														{ c.label || c.name }
													</option>
												) ) }
											</select>
											<select aria-label={ __( 'Operator', 'nsol-custom-fields' ) } value={ rule.operator } onChange={ ( e ) => set( { operator: e.target.value } ) }>
												{ ops.map( ( o ) => (
													<option key={ o.value } value={ o.value }>
														{ o.label }
													</option>
												) ) }
											</select>
											{ op.needsValue && (
												<input
													type="text"
													aria-label={ __( 'Value', 'nsol-custom-fields' ) }
													value={ rule.value }
													onChange={ ( e ) => set( { value: e.target.value } ) }
												/>
											) }
											<button
												type="button"
												className="button-link button-link-delete"
												onClick={ () => {
													const next = removeAt( rules, ri );
													onChange( next.length ? replaceAt( logic, gi, next ) : removeAt( logic, gi ) );
												} }
											>
												{ __( 'Remove', 'nsol-custom-fields' ) }
											</button>
										</div>
									</div>
								);
							} ) }
							<button type="button" className="button" onClick={ () => onChange( replaceAt( logic, gi, [ ...rules, blank() ] ) ) }>
								{ __( 'and', 'nsol-custom-fields' ) }
							</button>
						</div>
					) ) }
					<button type="button" className="button" onClick={ () => onChange( [ ...logic, [ blank() ] ] ) }>
						{ __( 'Add rule group (or)', 'nsol-custom-fields' ) }
					</button>
				</div>
			) }
		</fieldset>
	);
}
