import apiFetch from '@wordpress/api-fetch';

const post = ( route, data ) => apiFetch( { path: `/nsol/v1/blocks/${ route }`, method: 'POST', data } );

export const blocksApi = {
	form: ( name, data, postId ) => post( 'form', { name, data, post_id: postId } ),
	values: ( name, form, data, postId ) => post( 'values', { name, form, data, post_id: postId } ),
	render: ( name, attributes, postId ) => post( 'render', { name, attributes, post_id: postId } ),
};
