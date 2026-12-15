import { useState, useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { api } from '../api';
import { replaceAt, removeAt } from '../util';

function RuleRow( { rule, config, onChange, onRemove, id } ) {
	const [ choices, setChoices ] = useState( null );
	const [ error, setError ] = useState( '' );

	useEffect( () => {
		let live = true;
		setChoices( null );
		setError( '' );
		api.choices( rule.param )
			.then( ( list ) => live && setChoices( list ) )
			.catch( ( e ) => live && setError( e.message || __( 'Could not load choices.', 'nsol-custom-fields' ) ) );
		return () => {
			live = false;
		};
	}, [ rule.param ] );

	const groups = {};
	config.locationParams.forEach( ( p ) => {
		( groups[ p.group ] = groups[ p.group ] || [] ).push( p );
	} );

	return (
		<div className="nsol-rule">
			<select
				aria-label={ __( 'Rule parameter', 'nsol-custom-fields' ) }
				value={ rule.param }
				onChange={ ( e ) => onChange( { param: e.target.value, operator: rule.operator, value: '' } ) }
			>
				{ Object.entries( groups ).map( ( [ group, params ] ) => (
					<optgroup key={ group } label={ group }>
						{ params.map( ( p ) => (
							<option key={ p.param } value={ p.param }>
								{ p.label }
							</option>
						) ) }
					</optgroup>
				) ) }
			</select>
			<select aria-label={ __( 'Operator', 'nsol-custom-fields' ) } value={ rule.operator } onChange={ ( e ) => onChange( { ...rule, operator: e.target.value } ) }>
				{ config.operators.map( ( o ) => (
					<option key={ o.value } value={ o.value }>
						{ o.label }
					</option>
				) ) }
			</select>
			{ error ? (
				<span className="nsol-error" role="alert">{ error }</span>
			) : (
				<select
					id={ id }
					aria-label={ __( 'Value', 'nsol-custom-fields' ) }
					value={ rule.value }
					disabled={ choices === null }
					onChange={ ( e ) => onChange( { ...rule, value: e.target.value } ) }
				>
					<option value="">{ choices === null ? __( 'Loading…', 'nsol-custom-fields' ) : __( '— Select —', 'nsol-custom-fields' ) }</option>
					{ ( choices || [] ).map( ( c ) => (
						<option key={ c.value } value={ c.value }>
							{ c.label }
						</option>
					) ) }
					{ choices && rule.value && ! choices.some( ( c ) => c.value === rule.value ) && (
						<option value={ rule.value }>{ rule.value }</option>
					) }
				</select>
			) }
			<button type="button" className="button-link button-link-delete" onClick={ onRemove }>
				{ __( 'Remove', 'nsol-custom-fields' ) }
			</button>
		</div>
	);
}

/** OR of AND groups. */
export default function LocationEditor( { location, config, onChange } ) {
	const firstParam = config.locationParams[ 0 ]?.param || 'post_type';
	const blank = () => ( { param: firstParam, operator: '==', value: '' } );

	return (
		<div className="nsol-location">
			<p className="description">
				{ __( 'Show this field group if', 'nsol-custom-fields' ) }
			</p>
			{ location.length === 0 && (
				<p className="nsol-empty">{ __( 'No rules: this group will not be shown anywhere.', 'nsol-custom-fields' ) }</p>
			) }
			{ location.map( ( rules, gi ) => (
				<div className="nsol-rule-group" key={ gi }>
					{ gi > 0 && <div className="nsol-or">{ __( 'or', 'nsol-custom-fields' ) }</div> }
					{ rules.map( ( rule, ri ) => (
						<div key={ ri }>
							{ ri > 0 && <div className="nsol-and">{ __( 'and', 'nsol-custom-fields' ) }</div> }
							<RuleRow
								id={ `nsol-rule-${ gi }-${ ri }` }
								rule={ rule }
								config={ config }
								onChange={ ( next ) => onChange( replaceAt( location, gi, replaceAt( rules, ri, next ) ) ) }
								onRemove={ () => {
									const nextRules = removeAt( rules, ri );
									onChange( nextRules.length ? replaceAt( location, gi, nextRules ) : removeAt( location, gi ) );
								} }
							/>
						</div>
					) ) }
					<button type="button" className="button" onClick={ () => onChange( replaceAt( location, gi, [ ...rules, blank() ] ) ) }>
						{ __( 'and', 'nsol-custom-fields' ) }
					</button>
				</div>
			) ) }
			<button type="button" className="button" onClick={ () => onChange( [ ...location, [ blank() ] ] ) }>
				{ __( 'Add rule group (or)', 'nsol-custom-fields' ) }
			</button>
		</div>
	);
}
