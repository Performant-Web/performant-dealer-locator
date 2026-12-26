/* Settings import on the Display tab (SPEC F17): read the file, preview through POST /settings/import, then Apply. */
( function () {
	'use strict';
	var input = document.getElementById( 'perfdealer-transfer-file' );
	var out = document.getElementById( 'perfdealer-transfer-result' );
	var cfg = window.perfdealerTransfer;
	if ( ! input || ! out || ! cfg ) {
		return;
	}

	function el( tag, cls, text ) {
		var node = document.createElement( tag );
		if ( cls ) {
			node.className = cls;
		}
		if ( text ) {
			node.textContent = text;
		}
		return node;
	}

	function show( message, kind ) {
		out.textContent = '';
		out.appendChild( el( 'div', 'notice notice-' + kind + ' inline' ) ).appendChild( el( 'p', '', message ) );
	}

	function value( v ) {
		return typeof v === 'string' ? v : JSON.stringify( v );
	}

	function post( json, apply ) {
		return fetch( cfg.import, {
			method: 'POST',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce },
			body: JSON.stringify( apply ? { json: json, apply: true } : { json: json } )
		} ).then( function ( res ) {
			return res.json().then( function ( data ) {
				return { ok: res.ok, data: data };
			} );
		} );
	}

	function fail( err ) {
		show( err && err.message ? err.message : cfg.i18n.network, 'error' );
	}

	function preview( json, answer ) {
		out.textContent = '';
		out.appendChild( el( 'div', 'notice notice-info inline' ) ).appendChild( el( 'p', '', answer.summary ) );
		var list = el( 'ul', 'ul-disc' );
		( answer.changes || [] ).forEach( function ( c ) {
			list.appendChild( el( 'li', '', c.key + ': ' + value( c.from ) + ' → ' + value( c.to ) ) );
		} );
		( answer.ignored || [] ).forEach( function ( i ) {
			list.appendChild( el( 'li', '', i.key + ': ' + i.reason ) );
		} );
		out.appendChild( list );
		var apply = el( 'button', 'button button-primary', cfg.i18n.apply );
		apply.type = 'button';
		var cancel = el( 'button', 'button', cfg.i18n.cancel );
		cancel.type = 'button';
		var row = el( 'p' );
		row.appendChild( apply );
		row.appendChild( document.createTextNode( ' ' ) );
		row.appendChild( cancel );
		out.appendChild( row );
		cancel.addEventListener( 'click', function () {
			out.textContent = '';
			input.value = '';
		} );
		apply.addEventListener( 'click', function () {
			apply.disabled = true;
			post( json, true ).then( function ( r ) {
				if ( ! r.ok ) {
					apply.disabled = false;
					return fail( r.data );
				}
				show( cfg.i18n.done, 'success' );
				setTimeout( function () {
					window.location.reload();
				}, 1000 );
			} ).catch( fail );
		} );
	}

	input.addEventListener( 'change', function () {
		var file = input.files && input.files[ 0 ];
		out.textContent = '';
		if ( ! file ) {
			return;
		}
		if ( file.size > cfg.max ) {
			show( cfg.i18n.too_big, 'error' );
			return;
		}
		var reader = new FileReader();
		reader.onerror = function () {
			show( cfg.i18n.read, 'error' );
		};
		reader.onload = function () {
			var json = String( reader.result );
			post( json, false ).then( function ( r ) {
				return r.ok ? preview( json, r.data ) : fail( r.data );
			} ).catch( fail );
		};
		reader.readAsText( file );
	} );
}() );
