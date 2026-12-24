/* The dealer editor's "Find on map": one geocoder lookup per click, through POST /geocode-dealer. Vanilla JS, no build. */
( function () {
	var button = document.getElementById( 'perfdealer-find-on-map' );
	var status = document.getElementById( 'perfdealer-find-status' );
	var source = document.getElementById( 'perfdealer_geo_source' );
	var lat = document.getElementById( 'perfdealer_lat' );
	var lng = document.getElementById( 'perfdealer_lng' );
	if ( ! button || ! status || ! source || ! lat || ! lng || ! window.wp || ! window.wp.apiFetch ) {
		return;
	}
	var names = [ 'address1', 'address2', 'city', 'region', 'postcode', 'country' ];

	function value( name ) {
		var el = document.getElementById( 'perfdealer_' + name );
		return el ? el.value : '';
	}

	[ lat, lng ].forEach( function ( el ) {
		el.addEventListener( 'input', function () {
			source.value = '';
		} );
	} );

	button.addEventListener( 'click', function () {
		var data = {};
		names.forEach( function ( name ) {
			data[ name ] = value( name );
		} );
		button.disabled = true;
		status.textContent = '';
		window.wp.apiFetch( { path: '/performant-dealers/v1/geocode-dealer', method: 'POST', data: data } )
			.then( function ( res ) {
				if ( res && res.found ) {
					lat.value = String( res.lat );
					lng.value = String( res.lng );
					source.value = 'lookup';
					status.textContent = '';
				} else {
					status.textContent = ( res && res.message ) || '';
				}
			} )
			.catch( function ( err ) {
				status.textContent = ( err && err.message ) || '';
			} )
			.then( function () {
				button.disabled = false;
			} );
	} );
}() );
