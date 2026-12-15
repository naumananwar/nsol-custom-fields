import { useState, useRef, useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { TYPE_HINTS } from './ui';

const CATEGORIES = () => [
	[ 'basic', __( 'Basic', 'nsol-custom-fields' ) ],
	[ 'content', __( 'Content', 'nsol-custom-fields' ) ],
	[ 'relational', __( 'Relational', 'nsol-custom-fields' ) ],
	[ 'advanced', __( 'Advanced', 'nsol-custom-fields' ) ],
	[ 'layout', __( 'Layout', 'nsol-custom-fields' ) ],
];

/**
 * Field type selector: a searchable grid grouped by category. Type to filter, arrow keys to move, Enter to choose,
 * Escape to close.
 */
export default function TypePicker( { types, value, onChange, id } ) {
	const [ open, setOpen ] = useState( false );
	const [ query, setQuery ] = useState( '' );
	const [ active, setActive ] = useState( 0 );
	const root = useRef( null );
	const button = useRef( null );
	const hints = TYPE_HINTS();
	const current = types.find( ( t ) => t.type === value );
	const q = query.trim().toLowerCase();
	const matches = types.filter( ( t ) => `${ t.label } ${ t.type } ${ hints[ t.type ] || '' }`.toLowerCase().includes( q ) );
	// The order the grid shows them in (by category), which is the order the arrow keys follow.
	const ordered = CATEGORIES().flatMap( ( [ cat ] ) => matches.filter( ( t ) => ( t.category || 'basic' ) === cat ) );
	const known = new Set( CATEGORIES().map( ( [ c ] ) => c ) );
	ordered.push( ...matches.filter( ( t ) => ! known.has( t.category || 'basic' ) ) );

	useEffect( () => {
		if ( ! open ) {
			return undefined;
		}
		const close = ( e ) => {
			if ( root.current && ! root.current.contains( e.target ) ) {
				setOpen( false );
			}
		};
		document.addEventListener( 'mousedown', close );
		return () => document.removeEventListener( 'mousedown', close );
	}, [ open ] );

	useEffect( () => setActive( 0 ), [ query ] );

	const choose = ( type ) => {
		onChange( type );
		setOpen( false );
		setQuery( '' );
		button.current?.focus();
	};

	const onKeyDown = ( e ) => {
		if ( e.key === 'Escape' ) {
			e.preventDefault();
			setOpen( false );
			button.current?.focus();
		} else if ( e.key === 'Enter' && ordered[ active ] ) {
			e.preventDefault();
			choose( ordered[ active ].type );
		} else if ( [ 'ArrowDown', 'ArrowRight' ].includes( e.key ) && ordered.length ) {
			e.preventDefault();
			setActive( ( active + ( e.key === 'ArrowDown' ? 3 : 1 ) ) % ordered.length );
		} else if ( [ 'ArrowUp', 'ArrowLeft' ].includes( e.key ) && ordered.length ) {
			e.preventDefault();
			setActive( ( active - ( e.key === 'ArrowUp' ? 3 : 1 ) + ordered.length * 3 ) % ordered.length );
		}
	};

	return (
		<div className="nsol-type-picker" ref={ root }>
			<button
				type="button"
				id={ id }
				ref={ button }
				className="button nsol-type-picker__button"
				aria-haspopup="listbox"
				aria-expanded={ open }
				onClick={ () => setOpen( ! open ) }
			>
				<span className={ `dashicons ${ current?.icon || 'dashicons-admin-generic' }` } aria-hidden="true" />
				{ current?.label || value }
			</button>
			{ open && (
				<div className="nsol-type-picker__popover">
					<input
						type="search"
						autoFocus
						value={ query }
						placeholder={ __( 'Search field types…', 'nsol-custom-fields' ) }
						aria-label={ __( 'Search field types', 'nsol-custom-fields' ) }
						onChange={ ( e ) => setQuery( e.target.value ) }
						onKeyDown={ onKeyDown }
					/>
					<ul role="listbox" aria-label={ __( 'Field types', 'nsol-custom-fields' ) }>
						{ matches.length === 0 && (
							<li className="nsol-type-picker__empty">
								{ __( 'No matching field type.', 'nsol-custom-fields' ) }
							</li>
						) }
						{ CATEGORIES().map( ( [ cat, catLabel ] ) => {
							const inCat = matches.filter( ( t ) => ( t.category || 'basic' ) === cat );
							if ( inCat.length === 0 ) {
								return null;
							}
							return (
								<li key={ cat } role="presentation" className="nsol-type-picker__group">
									<span className="nsol-type-picker__heading">{ catLabel }</span>
									<ul role="group" aria-label={ catLabel }>
										{ inCat.map( ( t ) => {
											const isActive = ordered[ active ]?.type === t.type;
											return (
												<li key={ t.type } role="option" aria-selected={ t.type === value }>
													<button
														type="button"
														className={ isActive ? 'is-active' : '' }
														title={ hints[ t.type ] || t.label }
														onMouseEnter={ () => setActive( ordered.indexOf( t ) ) }
														onClick={ () => choose( t.type ) }
													>
														<span className={ `dashicons ${ t.icon }` } aria-hidden="true" />
														{ t.label }
													</button>
												</li>
											);
										} ) }
									</ul>
								</li>
							);
						} ) }
					</ul>
					<p className="nsol-type-picker__hint" aria-live="polite">
						<span>{ ordered[ active ] ? hints[ ordered[ active ].type ] || ordered[ active ].label : '' }</span>
						<span>{ __( '↑↓ to move · Enter to choose', 'nsol-custom-fields' ) }</span>
					</p>
				</div>
			) }
		</div>
	);
}
