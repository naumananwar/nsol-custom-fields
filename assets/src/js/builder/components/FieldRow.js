import { __, sprintf } from '@wordpress/i18n';
import TypePicker from './TypePicker';
import SchemaFields from './SchemaFields';
import ConditionalEditor from './ConditionalEditor';
import FieldList from './FieldList';
import LayoutsEditor from './LayoutsEditor';
import { CopyChip, Switch } from './ui';
import { slugify } from '../util';

export default function FieldRow( {
	field,
	index,
	count,
	types,
	siblings,
	open,
	onToggle,
	onChange,
	onDuplicate,
	onDelete,
	onMove,
	dragHandleProps,
	rowProps,
	isDropTarget,
} ) {
	const typeDef = types.find( ( t ) => t.type === field.type );
	const idPrefix = `nsol-field-${ field.key }`;
	const set = ( patch ) => onChange( { ...field, ...patch } );
	const supports = typeDef?.supports || {};
	const hasDefault = typeDef && 'default_value' in typeDef.defaults;
	const hasPlaceholder = typeDef && 'placeholder' in typeDef.defaults;
	const schema = typeDef?.schema || [];
	const logicCount = ( field.conditional_logic || [] ).length;
	const wrapperSet = !! ( field.wrapper?.width || field.wrapper?.class || field.wrapper?.id );
	const hasOptions = hasDefault || hasPlaceholder || schema.length > 0;

	const changeType = ( newType ) => {
		if ( newType === field.type ) {
			return;
		}
		const next = types.find( ( t ) => t.type === newType );
		const oldKind = typeDef?.supports?.sub_fields || null;
		const newKind = next?.supports?.sub_fields || null;
		const hasChildren = ( field.sub_fields || [] ).length > 0 || ( field.layouts || [] ).some( ( l ) => ( l.sub_fields || [] ).length > 0 );
		// Children survive a change between types that hold the same kind of children (repeater <-> group).
		const keepChildren = oldKind !== null && oldKind === newKind;
		// eslint-disable-next-line no-alert
		if ( hasChildren && ! keepChildren && ! window.confirm( __( 'Changing the type removes the fields inside this field. Continue?', 'nsol-custom-fields' ) ) ) {
			return;
		}
		// Keep the common settings; reset everything specific to the old type.
		const common = {
			key: field.key,
			id: field.id,
			label: field.label,
			name: field.name,
			instructions: field.instructions,
			required: field.required,
			wrapper: field.wrapper,
			conditional_logic: field.conditional_logic || [],
			_isNew: field._isNew,
		};
		onChange( {
			...common,
			type: newType,
			...next.defaults,
			...( newKind === 'fields' ? { sub_fields: keepChildren ? field.sub_fields || [] : [] } : {} ),
			...( newKind === 'layouts' ? { layouts: keepChildren ? field.layouts || [] : [] } : {} ),
		} );
	};

	const setLabel = ( label ) => {
		// While a field has never been saved, keep the name in sync with the label.
		const followLabel = field._isNew && ( field.name === '' || field.name === slugify( field.label ) );
		set( followLabel ? { label, name: slugify( label ) } : { label } );
	};

	const nameValid = /^[a-z0-9_-]*$/i.test( field.name || '' );

	return (
		<li
			className={ `nsol-field-row${ open ? ' is-open' : '' }${ isDropTarget ? ' is-drop-target' : '' }` }
			{ ...rowProps }
		>
			<div className="nsol-field-row__header">
				<span className="nsol-field-row__order">
					<span
						className="nsol-handle dashicons dashicons-move"
						role="img"
						aria-label={ __( 'Drag to reorder', 'nsol-custom-fields' ) }
						title={ __( 'Drag to reorder', 'nsol-custom-fields' ) }
						{ ...dragHandleProps }
					/>
					{ index + 1 }
				</span>
				<span className="nsol-type-icon" title={ typeDef?.label || field.type }>
					<span className={ `dashicons ${ typeDef?.icon || 'dashicons-admin-generic' }` } aria-hidden="true" />
				</span>
				<button type="button" className="nsol-field-row__title" aria-expanded={ open } onClick={ onToggle }>
					<strong>
						<span className="nsol-ellipsis">{ field.label || __( '(untitled field)', 'nsol-custom-fields' ) }</span>
						<span className="nsol-field-row__flags">
							{ field.required && <span className="nsol-badge">{ __( 'required', 'nsol-custom-fields' ) }</span> }
							{ logicCount > 0 && (
								<span className="nsol-pill" title={ __( 'Has conditional logic', 'nsol-custom-fields' ) }>
									<span className="dashicons dashicons-randomize" aria-hidden="true" />
									<span className="screen-reader-text">{ __( 'conditional', 'nsol-custom-fields' ) }</span>
								</span>
							) }
						</span>
					</strong>
					<code>{ field.name }</code>
					<span className="nsol-muted">{ typeDef?.label || field.type }</span>
				</button>
				<span className="nsol-field-row__actions">
					<button type="button" className="button-link nsol-act-hover" disabled={ index === 0 } onClick={ () => onMove( index, index - 1 ) } aria-label={ __( 'Move up', 'nsol-custom-fields' ) } title={ __( 'Move up', 'nsol-custom-fields' ) }>
						<span className="dashicons dashicons-arrow-up-alt2" aria-hidden="true" />
					</button>
					<button type="button" className="button-link nsol-act-hover" disabled={ index === count - 1 } onClick={ () => onMove( index, index + 1 ) } aria-label={ __( 'Move down', 'nsol-custom-fields' ) } title={ __( 'Move down', 'nsol-custom-fields' ) }>
						<span className="dashicons dashicons-arrow-down-alt2" aria-hidden="true" />
					</button>
					<button type="button" className="button-link nsol-act-hover" onClick={ onDuplicate } title={ __( 'Duplicate', 'nsol-custom-fields' ) }>
						<span className="dashicons dashicons-admin-page" aria-hidden="true" />
						<span className="nsol-act-text">{ __( 'Duplicate', 'nsol-custom-fields' ) }</span>
						<span className="screen-reader-text">{ sprintf( /* translators: %s: field label */ __( '%s field', 'nsol-custom-fields' ), field.label || field.name ) }</span>
					</button>
					<button type="button" className="button-link button-link-delete nsol-act-hover" onClick={ onDelete } title={ __( 'Delete', 'nsol-custom-fields' ) }>
						<span className="dashicons dashicons-trash" aria-hidden="true" />
						<span className="nsol-act-text">{ __( 'Delete', 'nsol-custom-fields' ) }</span>
						<span className="screen-reader-text">{ sprintf( /* translators: %s: field label */ __( '%s field', 'nsol-custom-fields' ), field.label || field.name ) }</span>
					</button>
				</span>
			</div>

			{ open && (
				<div className="nsol-field-row__body">
					<div className="nsol-section">
						<h3 className="nsol-section__title">{ __( 'General', 'nsol-custom-fields' ) }</h3>
						<div className="nsol-grid">
							<div className="nsol-setting">
								<label htmlFor={ `${ idPrefix }-type` }>{ __( 'Field type', 'nsol-custom-fields' ) }</label>
								<TypePicker id={ `${ idPrefix }-type` } types={ types } value={ field.type } onChange={ changeType } />
							</div>
							<div className="nsol-setting">
								<label htmlFor={ `${ idPrefix }-label` }>{ __( 'Field label', 'nsol-custom-fields' ) }</label>
								<input
									id={ `${ idPrefix }-label` }
									type="text"
									value={ field.label }
									placeholder={ __( 'e.g. Hero title', 'nsol-custom-fields' ) }
									autoFocus={ !! field._isNew && field.label === '' }
									onChange={ ( e ) => setLabel( e.target.value ) }
								/>
								<p className="description">{ __( 'Shown on the edit screen.', 'nsol-custom-fields' ) }</p>
							</div>
							<div className="nsol-setting">
								<label htmlFor={ `${ idPrefix }-name` }>{ __( 'Field name', 'nsol-custom-fields' ) }</label>
								<input id={ `${ idPrefix }-name` } type="text" value={ field.name } spellCheck={ false } onChange={ ( e ) => set( { name: e.target.value } ) } aria-invalid={ ! nameValid } />
								<p className={ `description${ nameValid ? '' : ' nsol-error' }` }>
									{ __( 'Used in code and as the meta key. Letters, numbers, underscores and dashes.', 'nsol-custom-fields' ) }
									{ ! field._isNew && ' ' + __( 'Changing the name of a saved field detaches it from values already stored under the old name.', 'nsol-custom-fields' ) }
								</p>
								{ field.name && nameValid && (
									<p className="nsol-name-hint">
										{ __( 'In your theme:', 'nsol-custom-fields' ) }
										<CopyChip value={ `nsol_get_field( '${ field.name }' )` } label={ __( 'Copy code', 'nsol-custom-fields' ) } />
									</p>
								) }
							</div>
							{ supports.required !== false ? (
								<div className="nsol-setting nsol-setting--switch">
									<span className="nsol-setting__label" aria-hidden="true">&nbsp;</span>
									<Switch
										id={ `${ idPrefix }-required` }
										checked={ !! field.required }
										onChange={ ( required ) => set( { required } ) }
										label={ __( 'Required', 'nsol-custom-fields' ) }
										description={ __( 'The post cannot be saved without a value.', 'nsol-custom-fields' ) }
									/>
								</div>
							) : (
								<div />
							) }
							{ supports.instructions !== false && (
								<div className="nsol-setting nsol-span-2">
									<label htmlFor={ `${ idPrefix }-instructions` }>{ __( 'Instructions', 'nsol-custom-fields' ) }</label>
									<textarea id={ `${ idPrefix }-instructions` } rows={ 2 } value={ field.instructions } placeholder={ __( 'Help text shown to editors (optional)', 'nsol-custom-fields' ) } onChange={ ( e ) => set( { instructions: e.target.value } ) } />
								</div>
							) }
						</div>
					</div>

					{ hasOptions && (
						<div className="nsol-section">
							<h3 className="nsol-section__title">
								{ sprintf( /* translators: %s: field type name */ __( '%s options', 'nsol-custom-fields' ), typeDef?.label || field.type ) }
							</h3>
							<div className="nsol-grid">
								{ hasDefault && (
									<div className="nsol-setting">
										<label htmlFor={ `${ idPrefix }-default` }>{ __( 'Default value', 'nsol-custom-fields' ) }</label>
										<input id={ `${ idPrefix }-default` } type="text" value={ field.default_value ?? '' } onChange={ ( e ) => set( { default_value: e.target.value } ) } />
									</div>
								) }
								{ hasPlaceholder && (
									<div className="nsol-setting">
										<label htmlFor={ `${ idPrefix }-placeholder` }>{ __( 'Placeholder', 'nsol-custom-fields' ) }</label>
										<input id={ `${ idPrefix }-placeholder` } type="text" value={ field.placeholder ?? '' } onChange={ ( e ) => set( { placeholder: e.target.value } ) } />
									</div>
								) }
								{ typeDef && <SchemaFields schema={ schema } field={ field } idPrefix={ idPrefix } onChange={ ( name, value ) => set( { [ name ]: value } ) } /> }
							</div>
						</div>
					) }

					{ supports.sub_fields === 'fields' && (
						<div className="nsol-nested">
							<h4>
								<span className="dashicons dashicons-editor-ul" aria-hidden="true" />
								{ __( 'Sub fields', 'nsol-custom-fields' ) }
							</h4>
							<FieldList fields={ field.sub_fields || [] } types={ types } onChange={ ( sub_fields ) => set( { sub_fields } ) } />
						</div>
					) }
					{ supports.sub_fields === 'layouts' && (
						<LayoutsEditor idPrefix={ idPrefix } layouts={ field.layouts || [] } types={ types } onChange={ ( layouts ) => set( { layouts } ) } />
					) }

					<details className="nsol-fold" open={ logicCount > 0 }>
						<summary>
							{ __( 'Conditional logic', 'nsol-custom-fields' ) }
							<span className="nsol-pill">{ logicCount > 0 ? __( 'On', 'nsol-custom-fields' ) : __( 'Off', 'nsol-custom-fields' ) }</span>
						</summary>
						<div className="nsol-fold__body">
							<ConditionalEditor
								idPrefix={ idPrefix }
								logic={ field.conditional_logic || [] }
								siblings={ siblings }
								types={ types }
								onChange={ ( conditional_logic ) => set( { conditional_logic } ) }
							/>
						</div>
					</details>

					<details className="nsol-fold" open={ wrapperSet }>
						<summary>
							{ __( 'Presentation', 'nsol-custom-fields' ) }
							<span className="nsol-pill">{ field.wrapper?.width ? `${ field.wrapper.width }%` : __( 'Full width', 'nsol-custom-fields' ) }</span>
						</summary>
						<div className="nsol-fold__body">
							<fieldset className="nsol-wrapper">
								<legend>{ __( 'Wrapper attributes', 'nsol-custom-fields' ) }</legend>
								<div className="nsol-setting">
									<label htmlFor={ `${ idPrefix }-width` }>{ __( 'Width (%)', 'nsol-custom-fields' ) }</label>
									<input id={ `${ idPrefix }-width` } type="number" min="1" max="100" placeholder="100" value={ field.wrapper?.width ?? '' } onChange={ ( e ) => set( { wrapper: { ...field.wrapper, width: e.target.value } } ) } />
								</div>
								<div className="nsol-setting">
									<label htmlFor={ `${ idPrefix }-class` }>{ __( 'CSS class', 'nsol-custom-fields' ) }</label>
									<input id={ `${ idPrefix }-class` } type="text" value={ field.wrapper?.class ?? '' } onChange={ ( e ) => set( { wrapper: { ...field.wrapper, class: e.target.value } } ) } />
								</div>
								<div className="nsol-setting">
									<label htmlFor={ `${ idPrefix }-wid` }>{ __( 'Element ID', 'nsol-custom-fields' ) }</label>
									<input id={ `${ idPrefix }-wid` } type="text" value={ field.wrapper?.id ?? '' } onChange={ ( e ) => set( { wrapper: { ...field.wrapper, id: e.target.value } } ) } />
								</div>
							</fieldset>
							<p className="description">{ __( 'Fields narrower than 100% sit side by side on the edit screen.', 'nsol-custom-fields' ) }</p>
						</div>
					</details>

					<div className="nsol-field-row__foot">
						<span className="nsol-foot-meta">
							{ __( 'Field key:', 'nsol-custom-fields' ) } <CopyChip value={ field.key } label={ __( 'Copy field key', 'nsol-custom-fields' ) } />
						</span>
						<button type="button" className="button" onClick={ onToggle }>
							{ __( 'Close field', 'nsol-custom-fields' ) }
						</button>
					</div>
				</div>
			) }
		</li>
	);
}
