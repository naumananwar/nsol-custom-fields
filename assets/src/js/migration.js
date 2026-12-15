import { createRoot } from '@wordpress/element';
import App from './migration/App';

const mount = document.getElementById( 'nsol-cf-migration' );
if ( mount ) {
	createRoot( mount ).render( <App /> );
}
