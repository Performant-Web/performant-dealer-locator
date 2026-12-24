/**
 * The visitor's map (SPEC F6). Loaded only when the visitor asks for the map, after Leaflet.
 * locator.js sends the results to the container as `perfdealer:results`; the strings come from there too.
 */
( function () {
	'use strict';

	const L = window.L;
	const START_ZOOM = 13;

	function escape( text ) {
		return String( text ).replace(
			/[&<>"']/g,
			( c ) =>
				( {
					'&': '&amp;',
					'<': '&lt;',
					'>': '&gt;',
					'"': '&quot;',
					"'": '&#39;',
				} )[ c ]
		);
	}

	function node( tag, text, attrs ) {
		const n = document.createElement( tag );
		if ( text ) {
			n.textContent = text;
		}
		Object.keys( attrs || {} ).forEach( ( k ) =>
			n.setAttribute( k, attrs[ k ] )
		);
		return n;
	}

	function popup( d, label ) {
		const box = node( 'div' );
		box.appendChild( node( 'strong', d.name ) );
		d.lines.forEach( ( line ) => box.appendChild( node( 'div', line ) ) );
		if ( /^https?:\/\//i.test( d.directions ) ) {
			box.appendChild( node( 'a', label, { href: d.directions } ) );
		}
		return box;
	}

	function start( root, area ) {
		const config = JSON.parse( root.getAttribute( 'data-perfdealer' ) );
		const map = L.map( area, { attributionControl: false } ).setView(
			[ 20, 0 ],
			2
		);
		const markers = L.layerGroup().addTo( map );
		let byId = {};
		let loaded = false;

		const tiles = L.tileLayer( config.tileUrl, { maxZoom: 19 } );
		tiles.on( 'tileload', () => {
			loaded = true;
		} );
		tiles.on( 'tileerror', () => {
			if ( ! loaded ) {
				root.dispatchEvent( new CustomEvent( 'perfdealer:maperror' ) );
			}
		} );
		tiles.addTo( map );

		const url = /^https?:\/\//i.test( config.tileAttributionUrl )
			? config.tileAttributionUrl
			: '';
		const text = escape( config.tileAttribution );
		L.control
			.attribution( { prefix: false } )
			.addAttribution(
				url ? '<a href="' + escape( url ) + '">' + text + '</a>' : text
			)
			.addTo( map );

		function draw( detail ) {
			markers.clearLayers();
			byId = {};
			const points = [];
			detail.dealers.forEach( ( d ) => {
				const number = d.number === null ? '' : d.number;
				const marker = L.marker( [ d.lat, d.lng ], {
					keyboard: false,
					icon: L.divIcon( {
						className: 'perfdealer-marker',
						html: '<span>' + number + '</span>',
						iconSize: [ 28, 28 ],
					} ),
				} );
				marker.bindPopup( popup( d, detail.directionsLabel ) );
				marker.on( 'popupopen', () =>
					root.dispatchEvent(
						new CustomEvent( 'perfdealer:current', {
							detail: { id: d.id },
						} )
					)
				);
				marker.addTo( markers );
				byId[ d.id ] = marker;
				points.push( [ d.lat, d.lng ] );
			} );
			if ( points.length === 1 ) {
				map.setView( points[ 0 ], START_ZOOM );
			} else if ( points.length ) {
				map.fitBounds( points, { padding: [ 24, 24 ] } );
			}
		}

		root.addEventListener( 'perfdealer:results', ( event ) =>
			draw( event.detail )
		);
		root.addEventListener( 'perfdealer:show', ( event ) => {
			const marker = byId[ event.detail.id ];
			if ( marker ) {
				map.setView( marker.getLatLng(), Math.max( map.getZoom(), START_ZOOM ) );
				marker.openPopup();
			}
		} );
	}

	window.perfdealerMap = start;
} )();
