import apiFetch from '@wordpress/api-fetch';

const NS = '/nsol/v1/definitions';

export const api = {
	config: () => apiFetch( { path: `${ NS }/config` } ),
	list: ( kind ) => apiFetch( { path: `${ NS }/${ kind }` } ),
	get: ( kind, id ) => apiFetch( { path: `${ NS }/${ kind }/${ id }` } ),
	create: ( kind, data ) => apiFetch( { path: `${ NS }/${ kind }`, method: 'POST', data } ),
	update: ( kind, id, data ) => apiFetch( { path: `${ NS }/${ kind }/${ id }`, method: 'PUT', data } ),
	remove: ( kind, id ) => apiFetch( { path: `${ NS }/${ kind }/${ id }`, method: 'DELETE' } ),
	duplicate: ( kind, id ) => apiFetch( { path: `${ NS }/${ kind }/${ id }/duplicate`, method: 'POST' } ),
	setActive: ( kind, id, active ) =>
		apiFetch( { path: `${ NS }/${ kind }/${ id }/active`, method: 'POST', data: { active } } ),
};
