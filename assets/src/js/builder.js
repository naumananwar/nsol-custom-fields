import { createRoot } from '@wordpress/element';
import App from './builder/App';

const mount = document.getElementById( 'nsol-cf-builder' );
if ( mount ) {
	const { pageUrl } = window.nsolCfBuilder || {};
	createRoot( mount ).render( <App pageUrl={ pageUrl } /> );
}
