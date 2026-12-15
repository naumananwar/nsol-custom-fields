import { __ } from '@wordpress/i18n';

/**
 * Google Map field. Works as plain address + coordinate inputs; with an API key (Settings) it adds
 * address autocomplete and a draggable marker.
 */
let loader = null;

function loadGoogle( key ) {
	if ( window.google?.maps?.places ) {
		return Promise.resolve( window.google );
	}
	if ( loader ) {
		return loader;
	}
	loader = new Promise( ( resolve, reject ) => {
		window.nsolCfMapReady = () => resolve( window.google );
		const script = document.createElement( 'script' );
		script.src = `https://maps.googleapis.com/maps/api/js?key=${ encodeURIComponent( key ) }&libraries=places&callback=nsolCfMapReady`;
		script.async = true;
		script.onerror = () => reject( new Error( 'Google Maps failed to load' ) );
		document.head.appendChild( script );
	} );
	return loader;
}

export function initMaps( root = document ) {
	const boxes = root.querySelectorAll( '.nsol-map' );
	if ( boxes.length === 0 ) {
		return;
	}
	const key = ( window.nsolCfFields?.mapsKey || '' ).replace( /[^A-Za-z0-9_-]/g, '' );

	boxes.forEach( ( box ) => {
		if ( box.dataset.nsolInit ) {
			return;
		}
		box.dataset.nsolInit = '1';

		if ( ! key ) {
			const note = document.createElement( 'p' );
			note.className = 'description';
			note.textContent = __( 'Add a Google Maps API key under Custom Fields → Settings to enable the map and address search. You can still type an address and coordinates.', 'nsol-custom-fields' );
			box.appendChild( note );
			return;
		}

		loadGoogle( key )
			.then( ( google ) => setup( google, box ) )
			.catch( () => {
				const note = document.createElement( 'p' );
				note.className = 'nsol-error';
				note.textContent = __( 'Google Maps could not be loaded. Check the API key.', 'nsol-custom-fields' );
				box.appendChild( note );
			} );
	} );
}

function setup( google, box ) {
	const address = box.querySelector( '.nsol-map__address' );
	const latInput = box.querySelector( '.nsol-map__lat' );
	const lngInput = box.querySelector( '.nsol-map__lng' );
	const zoomInput = box.querySelector( '.nsol-map__zoom' );
	const canvas = box.querySelector( '.nsol-map__canvas' );
	canvas.hidden = false;

	const num = ( v, fallback ) => ( v !== '' && ! Number.isNaN( parseFloat( v ) ) ? parseFloat( v ) : fallback );
	const centerLat = num( latInput.value, num( box.dataset.centerLat, 0 ) );
	const centerLng = num( lngInput.value, num( box.dataset.centerLng, 0 ) );
	const hasValue = latInput.value !== '' && lngInput.value !== '';

	const map = new google.maps.Map( canvas, {
		center: { lat: centerLat, lng: centerLng },
		zoom: num( zoomInput.value, 14 ),
		streetViewControl: false,
		mapTypeControl: false,
	} );
	const marker = new google.maps.Marker( { map, draggable: true, position: hasValue ? { lat: centerLat, lng: centerLng } : null } );
	const geocoder = new google.maps.Geocoder();

	const notify = ( el ) => el.dispatchEvent( new Event( 'change', { bubbles: true } ) );
	const setPosition = ( latLng, text ) => {
		marker.setPosition( latLng );
		latInput.value = String( Math.round( latLng.lat() * 1e6 ) / 1e6 );
		lngInput.value = String( Math.round( latLng.lng() * 1e6 ) / 1e6 );
		if ( text !== undefined ) {
			address.value = text;
		}
		notify( latInput );
	};

	map.addListener( 'click', ( e ) => {
		geocoder.geocode( { location: e.latLng }, ( results, status ) => {
			setPosition( e.latLng, status === 'OK' && results[ 0 ] ? results[ 0 ].formatted_address : undefined );
		} );
	} );
	marker.addListener( 'dragend', () => {
		const pos = marker.getPosition();
		geocoder.geocode( { location: pos }, ( results, status ) => {
			setPosition( pos, status === 'OK' && results[ 0 ] ? results[ 0 ].formatted_address : undefined );
		} );
	} );
	map.addListener( 'zoom_changed', () => {
		zoomInput.value = String( map.getZoom() );
	} );

	const auto = new google.maps.places.Autocomplete( address );
	auto.bindTo( 'bounds', map );
	auto.addListener( 'place_changed', () => {
		const place = auto.getPlace();
		if ( place?.geometry?.location ) {
			setPosition( place.geometry.location, place.formatted_address || address.value );
			map.setCenter( place.geometry.location );
		}
	} );
	// Enter in the address box must not submit the post form.
	address.addEventListener( 'keydown', ( e ) => {
		if ( e.key === 'Enter' ) {
			e.preventDefault();
		}
	} );

	// Typing coordinates moves the marker.
	const fromInputs = () => {
		const lat = parseFloat( latInput.value );
		const lng = parseFloat( lngInput.value );
		if ( ! Number.isNaN( lat ) && ! Number.isNaN( lng ) ) {
			const pos = new google.maps.LatLng( lat, lng );
			marker.setPosition( pos );
			map.setCenter( pos );
		}
	};
	latInput.addEventListener( 'change', fromInputs );
	lngInput.addEventListener( 'change', fromInputs );
}
