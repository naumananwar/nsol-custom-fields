import { __, sprintf } from '@wordpress/i18n';
import Picker from './Picker';
import { OPERATIONS, PRESETS, CONFLICT_MODES } from '../util';

/** Step 2: where to import from, what to import, and what to do about conflicts. */
export default function ChooseStep( { status, choices, setChoices, inspected, inspecting, inspectError, onBack, onPreview } ) {
	const set = ( patch ) => setChoices( { ...choices, ...patch } );
	const toggle = ( list, value ) => ( list.includes( value ) ? list.filter( ( x ) => x !== value ) : [ ...list, value ] );
	const ops = choices.operations;
	const has = ( op ) => ops.includes( op );
	const acf = status.acf;

	const readFile = ( file ) => {
		if ( ! file ) {
			return;
		}
		file.text().then( ( text ) => set( { jsonText: text, sources: choices.sources.includes( 'json_text' ) ? choices.sources : [ ...choices.sources, 'json_text' ] } ) );
	};

	const groupItems = ( inspected?.groups || [] ).map( ( g ) => ( {
		id: g.key,
		title: g.title || g.key,
		sub: sprintf( /* translators: %d: number of fields */ __( '(%d fields)', 'nsol-custom-fields' ), g.total_fields ),
	} ) );
	const fieldItems = ( inspected?.groups || [] ).flatMap( ( g ) => g.fields.map( ( f ) => ( { id: f.key, title: f.label || f.name, sub: `${ f.name } · ${ f.type } · ${ g.title }` } ) ) );
	const defItems = ( list ) => ( inspected?.[ list ] || [] ).map( ( d ) => ( { id: d.id, title: d.title || d.id, sub: d.id } ) );

	const needsJson = choices.sources.includes( 'json_text' ) && ! choices.jsonText.trim();
	const noSource = choices.sources.length === 0;
	const noOps = ops.length === 0;
	const fieldsIncomplete = has( 'fields' ) && ( choices.selectedFields.length === 0 || ( ! choices.targetGroup && ! choices.newGroupTitle.trim() ) );
	const canContinue = ! needsJson && ! noSource && ! noOps && ! fieldsIncomplete && ! inspecting;

	return (
		<section aria-labelledby="nsol-mig-choose">
			<h2 id="nsol-mig-choose">{ __( 'What to import', 'nsol-custom-fields' ) }</h2>

			<fieldset className="nsol-picker">
				<legend>{ __( '1. Where from', 'nsol-custom-fields' ) }</legend>
				<ul className="nsol-checklist">
					<li>
						<label>
							<input type="checkbox" checked={ choices.sources.includes( 'database' ) } onChange={ () => set( { sources: toggle( choices.sources, 'database' ) } ) } />{ ' ' }
							{ sprintf( /* translators: %d: number of groups */ __( 'ACF field groups stored in the database (%d groups)', 'nsol-custom-fields' ), status.config.groups ) }
						</label>
					</li>
					<li>
						<label>
							<input type="checkbox" disabled={ acf.status !== 'active' } checked={ choices.sources.includes( 'php' ) } onChange={ () => set( { sources: toggle( choices.sources, 'php' ) } ) } />{ ' ' }
							{ __( 'Field groups registered in PHP code', 'nsol-custom-fields' ) }
							{ acf.status !== 'active' ? <span className="nsol-muted"> { __( '(needs ACF active)', 'nsol-custom-fields' ) }</span> : <span className="nsol-muted"> ({ status.config.php_groups ?? 0 })</span> }
						</label>
					</li>
					{ status.json.map( ( dir ) => (
						<li key={ dir.id }>
							<label>
								<input type="checkbox" checked={ choices.sources.includes( `json_dir:${ dir.id }` ) } onChange={ () => set( { sources: toggle( choices.sources, `json_dir:${ dir.id }` ) } ) } />{ ' ' }
								{ sprintf( /* translators: 1: folder, 2: number of files */ __( 'ACF local JSON folder %1$s (%2$d files)', 'nsol-custom-fields' ), dir.label, dir.files ) }
							</label>
						</li>
					) ) }
					<li>
						<label>
							<input type="checkbox" checked={ choices.sources.includes( 'json_text' ) } onChange={ () => set( { sources: toggle( choices.sources, 'json_text' ) } ) } />{ ' ' }
							{ __( 'An ACF export (paste JSON or choose a file)', 'nsol-custom-fields' ) }
						</label>
					</li>
				</ul>
				{ choices.sources.includes( 'json_text' ) && (
					<div className="nsol-setting">
						<label htmlFor="nsol-mig-json">{ __( 'ACF JSON', 'nsol-custom-fields' ) }</label>
						<textarea id="nsol-mig-json" rows={ 6 } value={ choices.jsonText } onChange={ ( e ) => set( { jsonText: e.target.value } ) } />
						<p>
							<label htmlFor="nsol-mig-file">{ __( 'Or choose a .json file:', 'nsol-custom-fields' ) }</label>{ ' ' }
							<input id="nsol-mig-file" type="file" accept=".json,application/json" onChange={ ( e ) => readFile( e.target.files && e.target.files[ 0 ] ) } />
						</p>
					</div>
				) }
				{ inspecting && <p role="status" className="nsol-muted">{ __( 'Reading the source…', 'nsol-custom-fields' ) }</p> }
				{ inspectError && <p role="alert" className="notice notice-error inline">{ inspectError }</p> }
				{ inspected && inspected.notes.length > 0 && (
					<ul className="nsol-notes">
						{ inspected.notes.map( ( n, i ) => <li key={ i }>{ n }</li> ) }
					</ul>
				) }
			</fieldset>

			<fieldset className="nsol-picker">
				<legend>{ __( '2. What to import', 'nsol-custom-fields' ) }</legend>
				<p>
					{ PRESETS.map( ( p ) => (
						<button key={ p.id } type="button" className="button" onClick={ () => set( { operations: p.operations } ) } style={ { marginRight: 6 } }>{ p.label }</button>
					) ) }
				</p>
				<ul className="nsol-checklist">
					{ OPERATIONS.map( ( op ) => (
						<li key={ op.id }>
							<label>
								<input type="checkbox" checked={ has( op.id ) } onChange={ () => set( { operations: toggle( ops, op.id ), repair: op.id === 'repair' ? ! has( 'repair' ) : choices.repair } ) } /> <strong>{ op.label }</strong>
								{ op.help ? <span className="nsol-muted"> — { op.help }</span> : null }
							</label>
						</li>
					) ) }
				</ul>
			</fieldset>

			{ has( 'groups' ) && <Picker label={ __( 'Which field groups', 'nsol-custom-fields' ) } items={ groupItems } value={ choices.selectAllGroups ? null : choices.selectedGroups } onChange={ ( v ) => set( v === null ? { selectAllGroups: true } : { selectAllGroups: false, selectedGroups: v } ) } emptyText={ __( 'No field groups were found in the chosen sources.', 'nsol-custom-fields' ) } /> }

			{ has( 'fields' ) && (
				<fieldset className="nsol-picker">
					<legend>{ __( 'Which fields, and where to put them', 'nsol-custom-fields' ) }</legend>
					<Picker label={ __( 'Fields (top level)', 'nsol-custom-fields' ) } items={ fieldItems } value={ choices.selectedFields } onChange={ ( v ) => set( { selectedFields: v === null ? fieldItems.map( ( i ) => i.id ) : v } ) } />
					<div className="nsol-setting">
						<label htmlFor="nsol-mig-target">{ __( 'Add them to', 'nsol-custom-fields' ) }</label>
						<select id="nsol-mig-target" value={ choices.targetGroup } onChange={ ( e ) => set( { targetGroup: e.target.value } ) }>
							<option value="">{ __( '— a new field group —', 'nsol-custom-fields' ) }</option>
							{ ( inspected?.target_groups || [] ).map( ( g ) => <option key={ g.key } value={ g.key }>{ g.title }</option> ) }
						</select>
					</div>
					{ ! choices.targetGroup && (
						<div className="nsol-setting">
							<label htmlFor="nsol-mig-newtitle">{ __( 'New group title', 'nsol-custom-fields' ) }</label>
							<input id="nsol-mig-newtitle" type="text" value={ choices.newGroupTitle } onChange={ ( e ) => set( { newGroupTitle: e.target.value } ) } />
						</div>
					) }
				</fieldset>
			) }
			{ has( 'post_types' ) && <Picker label={ __( 'Which post types', 'nsol-custom-fields' ) } items={ defItems( 'post_types' ) } value={ choices.selectedPostTypes } onChange={ ( v ) => set( { selectedPostTypes: v } ) } emptyText={ __( 'No ACF post types were found.', 'nsol-custom-fields' ) } /> }
			{ has( 'taxonomies' ) && <Picker label={ __( 'Which taxonomies', 'nsol-custom-fields' ) } items={ defItems( 'taxonomies' ) } value={ choices.selectedTaxonomies } onChange={ ( v ) => set( { selectedTaxonomies: v } ) } emptyText={ __( 'No ACF taxonomies were found.', 'nsol-custom-fields' ) } /> }
			{ has( 'options_pages' ) && <Picker label={ __( 'Which options pages', 'nsol-custom-fields' ) } items={ defItems( 'options_pages' ) } value={ choices.selectedOptionsPages } onChange={ ( v ) => set( { selectedOptionsPages: v } ) } emptyText={ __( 'No ACF options pages were found.', 'nsol-custom-fields' ) } /> }

			<fieldset className="nsol-picker">
				<legend>{ __( '3. If something already exists here', 'nsol-custom-fields' ) }</legend>
				{ CONFLICT_MODES.map( ( mode ) => (
					<p key={ mode.id }>
						<label>
							<input type="radio" name="nsol-mig-conflict" checked={ choices.conflict === mode.id } onChange={ () => set( { conflict: mode.id } ) } /> <strong>{ mode.label }</strong>
							<span className="nsol-muted"> — { mode.help }</span>
						</label>
					</p>
				) ) }
			</fieldset>

			<p className="submit">
				<button type="button" className="button" onClick={ onBack }>{ __( 'Back', 'nsol-custom-fields' ) }</button>{ ' ' }
				<button type="button" className="button button-primary" disabled={ ! canContinue } onClick={ onPreview }>{ __( 'Preview what would happen', 'nsol-custom-fields' ) }</button>
				{ ! canContinue && ! inspecting && (
					<span className="nsol-muted" role="status"> { noSource ? __( 'Choose a source.', 'nsol-custom-fields' ) : needsJson ? __( 'Paste or choose the JSON.', 'nsol-custom-fields' ) : noOps ? __( 'Choose what to import.', 'nsol-custom-fields' ) : __( 'Pick the fields and where they go.', 'nsol-custom-fields' ) }</span>
				) }
			</p>
		</section>
	);
}
