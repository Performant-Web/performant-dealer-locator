/* The Fields tab (SPEC F11): add, move and remove rows, then save the whole list through POST /fields. */
( function () {
	'use strict';
	var form = document.getElementById( 'perfdealer-fields' );
	if ( ! form || ! window.perfdealerAdmin ) {
		return;
	}
	var cfg = window.perfdealerAdmin;
	var body = document.getElementById( 'perfdealer-fields-rows' );
	var add = document.getElementById( 'perfdealer-fields-add' );
	var limit = document.getElementById( 'perfdealer-fields-limit' );
	var empty = document.getElementById( 'perfdealer-fields-empty' );
	var result = document.getElementById( 'perfdealer-fields-result' );
	var tpl = document.getElementById( 'perfdealer-fields-template' );
	var max = parseInt( form.getAttribute( 'data-max' ), 10 );
	var text = JSON.parse( document.getElementById( 'perfdealer-fields-i18n' ).textContent );

	function show( message, ok ) {
		result.textContent = message;
		result.className = 'notice inline ' + ( ok ? 'notice-success' : 'notice-error' );
		result.hidden = false;
	}

	function refresh() {
		var count = body.rows.length;
		add.disabled = count >= max;
		limit.hidden = count < max;
		empty.hidden = count > 0;
	}

	add.addEventListener( 'click', function () {
		if ( body.rows.length >= max ) {
			return;
		}
		body.appendChild( tpl.content.cloneNode( true ) );
		refresh();
		body.rows[ body.rows.length - 1 ].querySelector( 'input' ).focus();
	} );

	body.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( 'button' );
		var row = button && button.closest( 'tr' );
		if ( ! row ) {
			return;
		}
		if ( button.hasAttribute( 'data-perfdealer-remove' ) ) {
			row.remove();
		} else if ( button.getAttribute( 'data-perfdealer-move' ) === '-1' && row.previousElementSibling ) {
			body.insertBefore( row, row.previousElementSibling );
		} else if ( button.getAttribute( 'data-perfdealer-move' ) === '1' && row.nextElementSibling ) {
			body.insertBefore( row.nextElementSibling, row );
		}
		refresh();
	} );

	form.addEventListener( 'submit', function ( event ) {
		event.preventDefault();
		var fields = Array.prototype.map.call( body.rows, function ( row ) {
			return {
				key: row.getAttribute( 'data-key' ) || '',
				label: row.querySelector( '[name=label]' ).value,
				type: row.querySelector( '[name=type]' ).value,
			};
		} );
		fetch( cfg.root + '/fields', {
			method: 'POST',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce },
			body: JSON.stringify( { fields: fields } ),
		} ).then( function ( response ) {
			return response.json().then( function ( data ) {
				if ( response.ok ) {
					Array.prototype.forEach.call( body.rows, function ( row, i ) {
						row.setAttribute( 'data-key', data.fields[ i ].key );
						var code = row.querySelector( 'code' );
						if ( ! code ) {
							code = document.createElement( 'code' );
							row.querySelector( 'label' ).parentNode.appendChild( document.createElement( 'br' ) );
							row.querySelector( 'label' ).parentNode.appendChild( code );
						}
						code.textContent = 'custom_' + data.fields[ i ].key;
					} );
					show( text.saved, true );
				} else {
					show( data.message || text.network, false );
				}
			} );
		} ).catch( function () {
			show( text.network, false );
		} );
	} );
	refresh();
}() );
