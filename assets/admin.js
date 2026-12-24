/* The Dealer Locator screen: saves through the REST routes. Vanilla JS, no build. */
( function () {
	var cfg = window.perfdealerAdmin;
	if ( ! cfg ) {
		return;
	}

	function send( path, body ) {
		return fetch( cfg.root + path, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce },
			body: body === undefined ? '{}' : JSON.stringify( body ),
		} ).then( function ( res ) {
			return res.json().catch( function () { return {}; } ).then( function ( data ) {
				return { ok: res.ok, data: data };
			} );
		} );
	}

	function clearErrors( form ) {
		form.querySelectorAll( '.perfdealer-error' ).forEach( function ( el ) { el.remove(); } );
		form.querySelectorAll( '[aria-invalid]' ).forEach( function ( el ) {
			el.removeAttribute( 'aria-invalid' );
			el.removeAttribute( 'aria-describedby' );
		} );
	}

	function showResult( el, ok, text ) {
		el.className = 'notice inline ' + ( ok ? 'notice-success' : 'notice-error' );
		el.textContent = text;
		el.hidden = false;
	}

	var form = document.getElementById( 'perfdealer-display' );
	if ( form ) {
		var result = document.getElementById( 'perfdealer-result' );
		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			clearErrors( form );
			var body = {
				unit: form.elements.unit.value,
				radius: form.elements.radius.value,
				results: form.elements.results.value,
				map_with_page: form.elements.map_with_page.checked,
				tile_url: form.elements.tile_url.value,
				tile_attribution: form.elements.tile_attribution.value,
				tile_attribution_url: form.elements.tile_attribution_url.value,
				address_search: form.elements.address_search.checked,
				countries: Array.prototype.map.call( form.elements.countries.selectedOptions, function ( o ) { return o.value; } ),
				geocoder_url: form.elements.geocoder_url.value,
			};
			send( '/settings', body ).then( function ( r ) {
				if ( r.ok ) {
					showResult( result, true, cfg.i18n.saved );
					return;
				}
				var field = r.data && r.data.data && r.data.data.field ? form.elements[ r.data.data.field ] : null;
				var message = ( r.data && r.data.message ) || cfg.i18n.network;
				if ( field ) {
					result.hidden = true;
					var note = document.createElement( 'p' );
					note.className = 'perfdealer-error description';
					note.id = 'perfdealer-error-' + field.name;
					note.style.color = '#d63638';
					note.textContent = message;
					field.setAttribute( 'aria-invalid', 'true' );
					field.setAttribute( 'aria-describedby', note.id );
					field.parentNode.appendChild( note );
					field.focus();
				} else {
					showResult( result, false, message );
				}
			} ).catch( function () {
				showResult( result, false, cfg.i18n.network );
			} );
		} );
	}

	var keep = document.querySelector( '[data-perfdealer-keep]' );
	if ( keep ) {
		var status = document.getElementById( 'perfdealer-keep-result' );
		keep.addEventListener( 'change', function () {
			send( '/settings', { keep_data: keep.checked } ).then( function ( r ) {
				status.textContent = r.ok ? cfg.i18n.saved_s : cfg.i18n.network;
			} ).catch( function () {
				status.textContent = cfg.i18n.network;
			} );
		} );
	}

	document.querySelectorAll( '[data-perfdealer-action="rebuild"]' ).forEach( function ( button ) {
		button.addEventListener( 'click', function () {
			button.disabled = true;
			send( '/dataset/rebuild' ).then( function () {
				window.location.reload();
			} ).catch( function () {
				button.disabled = false;
			} );
		} );
	} );
}() );
