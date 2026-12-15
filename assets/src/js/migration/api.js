import apiFetch from '@wordpress/api-fetch';

const NS = '/nsol/v1/migration';

export const api = {
	status: () => apiFetch( { path: `${ NS }/status` } ),
	dataCounts: ( refresh = false ) => apiFetch( { path: `${ NS }/data-counts${ refresh ? '?refresh=1' : '' }` } ),
	inspect: ( data ) => apiFetch( { path: `${ NS }/inspect`, method: 'POST', data } ),
	preview: ( data ) => apiFetch( { path: `${ NS }/preview`, method: 'POST', data } ),
	createRun: ( data ) => apiFetch( { path: `${ NS }/runs`, method: 'POST', data } ),
	runs: () => apiFetch( { path: `${ NS }/runs` } ),
	run: ( id ) => apiFetch( { path: `${ NS }/runs/${ id }` } ),
	step: ( id ) => apiFetch( { path: `${ NS }/runs/${ id }/step`, method: 'POST' } ),
	cancel: ( id ) => apiFetch( { path: `${ NS }/runs/${ id }/cancel`, method: 'POST' } ),
	rollback: ( id ) => apiFetch( { path: `${ NS }/runs/${ id }/rollback`, method: 'POST' } ),
	remove: ( id ) => apiFetch( { path: `${ NS }/runs/${ id }`, method: 'DELETE' } ),
};
