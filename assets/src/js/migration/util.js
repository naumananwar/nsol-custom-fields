import { __ } from '@wordpress/i18n';

/** What a person can ask the migration to do, in the order the page lists them. */
export const OPERATIONS = [
	{ id: 'groups', label: __( 'Field groups', 'nsol-custom-fields' ), help: __( 'All groups, or only the ones you pick.', 'nsol-custom-fields' ) },
	{ id: 'fields', label: __( 'Individual fields', 'nsol-custom-fields' ), help: __( 'Pick fields and add them to a group.', 'nsol-custom-fields' ) },
	{ id: 'post_types', label: __( 'Custom post types', 'nsol-custom-fields' ), help: '' },
	{ id: 'taxonomies', label: __( 'Custom taxonomies', 'nsol-custom-fields' ), help: '' },
	{ id: 'options_pages', label: __( 'Options pages', 'nsol-custom-fields' ), help: __( 'The pages themselves (menu, capability, icon).', 'nsol-custom-fields' ) },
	{ id: 'options_data', label: __( 'Options page values', 'nsol-custom-fields' ), help: __( 'Copied to this plugin. ACF\'s own rows are left as they are.', 'nsol-custom-fields' ) },
	{ id: 'data', label: __( 'Check existing data', 'nsol-custom-fields' ), help: __( 'Reads posts, users, terms and options to confirm every saved value has a definition and points at things that still exist. Changes nothing.', 'nsol-custom-fields' ) },
	{ id: 'repair', label: __( 'Add missing field references', 'nsol-custom-fields' ), help: __( 'Adds the hidden "_field" row for values that lack one. Only adds; never changes a value.', 'nsol-custom-fields' ) },
];

export const PRESETS = [
	{ id: 'all', label: __( 'Everything', 'nsol-custom-fields' ), operations: [ 'groups', 'post_types', 'taxonomies', 'options_pages', 'options_data', 'data' ] },
	{ id: 'groups', label: __( 'Field groups only', 'nsol-custom-fields' ), operations: [ 'groups' ] },
	{ id: 'check', label: __( 'Only check my data', 'nsol-custom-fields' ), operations: [ 'data' ] },
];

export const CONFLICT_MODES = [
	{ id: 'skip', label: __( 'Skip what already exists', 'nsol-custom-fields' ), help: __( 'Safest. Items that already exist here are left exactly as they are.', 'nsol-custom-fields' ) },
	{ id: 'update', label: __( 'Update what already exists', 'nsol-custom-fields' ), help: __( 'Refreshes existing items from ACF. Fields that exist only here are kept. The previous version is saved so you can roll back.', 'nsol-custom-fields' ) },
	{ id: 'duplicate', label: __( 'Create a copy with a new identifier', 'nsol-custom-fields' ), help: __( 'Imports a second, inactive copy with new keys, so nothing existing is touched.', 'nsol-custom-fields' ) },
];

export const PHASE_LABELS = {
	post_types: __( 'Importing post types', 'nsol-custom-fields' ),
	taxonomies: __( 'Importing taxonomies', 'nsol-custom-fields' ),
	options_pages: __( 'Importing options pages', 'nsol-custom-fields' ),
	groups: __( 'Importing field groups', 'nsol-custom-fields' ),
	options_data: __( 'Copying options page values', 'nsol-custom-fields' ),
	scan_posts: __( 'Checking post data', 'nsol-custom-fields' ),
	scan_users: __( 'Checking user data', 'nsol-custom-fields' ),
	scan_terms: __( 'Checking term data', 'nsol-custom-fields' ),
	scan_comments: __( 'Checking comment data', 'nsol-custom-fields' ),
	scan_options: __( 'Checking options data', 'nsol-custom-fields' ),
	repair: __( 'Adding missing references', 'nsol-custom-fields' ),
	verify: __( 'Verifying and writing the report', 'nsol-custom-fields' ),
};

export const STATUS_LABELS = {
	pending: __( 'Waiting', 'nsol-custom-fields' ),
	running: __( 'Running', 'nsol-custom-fields' ),
	complete: __( 'Complete', 'nsol-custom-fields' ),
	failed: __( 'Interrupted', 'nsol-custom-fields' ),
	cancelled: __( 'Cancelled', 'nsol-custom-fields' ),
	rolled_back: __( 'Rolled back', 'nsol-custom-fields' ),
};

export const ACTION_LABELS = {
	create: __( 'Will create', 'nsol-custom-fields' ),
	update: __( 'Will update', 'nsol-custom-fields' ),
	duplicate: __( 'Will copy', 'nsol-custom-fields' ),
	skip: __( 'Will skip', 'nsol-custom-fields' ),
	fail: __( 'Cannot import', 'nsol-custom-fields' ),
	created: __( 'Created', 'nsol-custom-fields' ),
	updated: __( 'Updated', 'nsol-custom-fields' ),
	duplicated: __( 'Copied', 'nsol-custom-fields' ),
	skipped: __( 'Skipped', 'nsol-custom-fields' ),
	failed: __( 'Failed', 'nsol-custom-fields' ),
};

/** Build the request every endpoint takes from the choices on the page. */
export function buildRequest( choices ) {
	const operations = choices.operations;
	const request = {
		sources: choices.sources,
		operations,
		conflict: choices.conflict,
		repair_references: !! choices.repair && operations.includes( 'repair' ),
	};
	if ( choices.sources.includes( 'json_text' ) ) {
		request.json_text = choices.jsonText;
	}
	const picked = ( list ) => ( list && list.length ? list : undefined );
	if ( operations.includes( 'groups' ) && choices.selectAllGroups === false ) {
		request.selected_groups = choices.selectedGroups;
	}
	if ( operations.includes( 'fields' ) ) {
		request.selected_fields = choices.selectedFields;
		if ( choices.targetGroup ) {
			request.target_group = choices.targetGroup;
		} else {
			request.new_group_title = choices.newGroupTitle;
		}
	}
	[ [ 'post_types', 'selectedPostTypes', 'selected_post_types' ], [ 'taxonomies', 'selectedTaxonomies', 'selected_taxonomies' ], [ 'options_pages', 'selectedOptionsPages', 'selected_options_pages' ] ].forEach( ( [ op, key, param ] ) => {
		if ( operations.includes( op ) && choices[ key ] !== null && choices[ key ] !== undefined ) {
			request[ param ] = picked( choices[ key ] ) || [];
		}
	} );
	return request;
}

export function formatDate( value ) {
	if ( ! value ) {
		return '';
	}
	const date = new Date( String( value ).replace( ' ', 'T' ) + ( /Z|[+-]\d\d:?\d\d$/.test( value ) ? '' : 'Z' ) );
	return Number.isNaN( date.getTime() ) ? String( value ) : date.toLocaleString();
}

export function plural( n, one, many ) {
	return n === 1 ? one : many;
}
