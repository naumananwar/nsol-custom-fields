import apiFetch from '@wordpress/api-fetch';

const NS = '/nsol/v1';

export const api = {
	config: () => apiFetch( { path: `${ NS }/builder/config` } ),
	choices: ( param ) =>
		apiFetch( { path: `${ NS }/location/choices?param=${ encodeURIComponent( param ) }` } ),
	list: () => apiFetch( { path: `${ NS }/field-groups` } ),
	get: ( id ) => apiFetch( { path: `${ NS }/field-groups/${ id }` } ),
	create: ( data ) => apiFetch( { path: `${ NS }/field-groups`, method: 'POST', data } ),
	update: ( id, data ) => apiFetch( { path: `${ NS }/field-groups/${ id }`, method: 'PUT', data } ),
	remove: ( id ) => apiFetch( { path: `${ NS }/field-groups/${ id }`, method: 'DELETE' } ),
	duplicate: ( id ) => apiFetch( { path: `${ NS }/field-groups/${ id }/duplicate`, method: 'POST' } ),
	setActive: ( id, active ) =>
		apiFetch( { path: `${ NS }/field-groups/${ id }/active`, method: 'POST', data: { active } } ),
	reorder: ( ids ) =>
		apiFetch( { path: `${ NS }/field-groups/reorder`, method: 'POST', data: { ids } } ),
};
