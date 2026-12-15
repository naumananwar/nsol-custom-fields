import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { api } from '../api';

const ACF_STATUS = {
	active: __( 'Active', 'nsol-custom-fields' ),
	installed_inactive: __( 'Installed, not active', 'nsol-custom-fields' ),
	not_installed: __( 'Not installed', 'nsol-custom-fields' ),
};

function Fact( { label, value, note } ) {
	return (
		<div className="nsol-fact">
			<dt>{ label }</dt>
			<dd>
				<strong>{ value }</strong>
				{ note ? <span className="nsol-muted"> { note }</span> : null }
			</dd>
		</div>
	);
}

/** Step 1: what ACF looks like on this site. */
export default function OverviewStep( { status, onStart } ) {
	const [ counts, setCounts ] = useState( null );
	const [ countError, setCountError ] = useState( '' );
	const [ loading, setLoading ] = useState( false );

	const load = ( refresh = false ) => {
		setLoading( true );
		setCountError( '' );
		api.dataCounts( refresh )
			.then( setCounts )
			.catch( ( e ) => setCountError( e.message || __( 'Could not count the existing data.', 'nsol-custom-fields' ) ) )
			.finally( () => setLoading( false ) );
	};
	useEffect( () => {
		load();
	}, [] );

	const { acf, config, json } = status;
	const hasData = config.groups + config.post_types + config.taxonomies + config.options_pages > 0 || ( config.php_groups || 0 ) > 0 || json.some( ( d ) => d.files > 0 );

	return (
		<section aria-labelledby="nsol-mig-overview">
			<h2 id="nsol-mig-overview">{ __( 'What was found', 'nsol-custom-fields' ) }</h2>

			<div className="notice notice-info inline">
				<p>
					<strong>{ __( 'Back up your database first.', 'nsol-custom-fields' ) }</strong>{ ' ' }
					{ __( 'The migration never changes or deletes ACF\'s field groups, fields, values or options, and every change it makes here can be rolled back. A backup is still the safest way to start.', 'nsol-custom-fields' ) }
				</p>
			</div>

			{ acf.status !== 'active' && hasData && (
				<div className="notice notice-warning inline">
					<p>{ __( 'ACF is not running, but its field groups and values are still in the database, so they can be imported. Groups registered in PHP code can only be read while ACF is active.', 'nsol-custom-fields' ) }</p>
				</div>
			) }
			{ ! hasData && (
				<div className="notice notice-warning inline">
					<p>{ __( 'No ACF field groups, post types, taxonomies or options pages were found. You can still import from a JSON file.', 'nsol-custom-fields' ) }</p>
				</div>
			) }

			<h3>{ __( 'Advanced Custom Fields', 'nsol-custom-fields' ) }</h3>
			<dl className="nsol-facts">
				<Fact label={ __( 'Status', 'nsol-custom-fields' ) } value={ ACF_STATUS[ acf.status ] || acf.status } />
				<Fact label={ __( 'Version', 'nsol-custom-fields' ) } value={ acf.version || '—' } />
				<Fact label={ __( 'ACF Pro', 'nsol-custom-fields' ) } value={ acf.pro ? __( 'Active', 'nsol-custom-fields' ) : __( 'Not active', 'nsol-custom-fields' ) } note={ acf.plugins.some( ( p ) => p.pro ) ? __( '(installed)', 'nsol-custom-fields' ) : '' } />
			</dl>

			<h3>{ __( 'Configuration', 'nsol-custom-fields' ) }</h3>
			<dl className="nsol-facts">
				<Fact label={ __( 'Field groups', 'nsol-custom-fields' ) } value={ config.groups } />
				<Fact label={ __( 'Fields (all levels)', 'nsol-custom-fields' ) } value={ config.fields } />
				<Fact label={ __( 'Custom post types', 'nsol-custom-fields' ) } value={ config.post_types } />
				<Fact label={ __( 'Custom taxonomies', 'nsol-custom-fields' ) } value={ config.taxonomies } />
				<Fact label={ __( 'Options pages', 'nsol-custom-fields' ) } value={ config.options_pages } />
				<Fact label={ __( 'Groups registered in PHP', 'nsol-custom-fields' ) } value={ config.php_groups === null ? '—' : config.php_groups } note={ config.php_groups === null ? __( '(needs ACF active)', 'nsol-custom-fields' ) : '' } />
				<Fact label={ __( 'Local JSON folders', 'nsol-custom-fields' ) } value={ json.length } note={ json.length ? sprintf( /* translators: %d: number of JSON files */ __( '(%d files)', 'nsol-custom-fields' ), json.reduce( ( n, d ) => n + d.files, 0 ) ) : '' } />
			</dl>

			<h3>{ __( 'Existing data', 'nsol-custom-fields' ) }</h3>
			{ loading && <p role="status">{ __( 'Counting existing data…', 'nsol-custom-fields' ) }</p> }
			{ countError && <p role="alert" className="notice notice-error inline">{ countError }</p> }
			{ counts && (
				<dl className="nsol-facts">
					<Fact label={ __( 'Posts with ACF data', 'nsol-custom-fields' ) } value={ counts.posts.objects } note={ sprintf( /* translators: %d: number of stored values */ __( '(%d stored fields)', 'nsol-custom-fields' ), counts.posts.refs ) } />
					<Fact label={ __( 'Users with ACF data', 'nsol-custom-fields' ) } value={ counts.users.objects } note={ sprintf( __( '(%d stored fields)', 'nsol-custom-fields' ), counts.users.refs ) } />
					<Fact label={ __( 'Terms with ACF data', 'nsol-custom-fields' ) } value={ counts.terms.objects } note={ sprintf( __( '(%d stored fields)', 'nsol-custom-fields' ), counts.terms.refs ) } />
					<Fact label={ __( 'Comments with ACF data', 'nsol-custom-fields' ) } value={ counts.comments.objects } note={ sprintf( __( '(%d stored fields)', 'nsol-custom-fields' ), counts.comments.refs ) } />
					<Fact label={ __( 'Options page values', 'nsol-custom-fields' ) } value={ counts.options.refs } />
				</dl>
			) }
			<p>
				<button type="button" className="button" onClick={ () => load( true ) } disabled={ loading }>
					{ __( 'Count again', 'nsol-custom-fields' ) }
				</button>
			</p>

			<p className="submit">
				<button type="button" className="button button-primary button-hero" onClick={ onStart }>
					{ __( 'Choose what to import', 'nsol-custom-fields' ) }
				</button>
			</p>
		</section>
	);
}
