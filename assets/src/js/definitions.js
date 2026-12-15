import { createRoot } from '@wordpress/element';
import App from './definitions/App';

const mount = document.getElementById( 'nsol-cf-definitions' );
if ( mount ) {
	const { pageUrl, fieldGroupsUrl } = window.nsolCfDefinitions || {};
	createRoot( mount ).render( <App kindSlug={ mount.dataset.kind } pageUrl={ pageUrl } fieldGroupsUrl={ fieldGroupsUrl } /> );
}
