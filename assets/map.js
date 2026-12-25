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
		if ( /^https?:\/\//i.test( d.image ) ) {
			box.appendChild(
				node( 'img', '', {
					src: d.image,
					alt: d.imageAlt || '',
					loading: 'lazy',
					class: 'perfdealer-image',
				} )
			);
		}
		box.appendChild( node( 'strong', d.name ) );
		d.lines.forEach( ( line ) => box.appendChild( node( 'div', line ) ) );
		if ( d.fax ) {
			box.appendChild( node( 'div', d.fax ) );
		}
		if ( d.description ) {
			box.appendChild(
				node( 'div', d.description, { class: 'perfdealer-description' } )
			);
		}
		if ( /^https?:\/\//i.test( d.directions ) ) {
			box.appendChild( node( 'a', label, { href: d.directions } ) );
		}
		return box;
	}

	/**
	 * A Leaflet map with the tile layer and the always-visible attribution.
	 * `onError` runs on a tile error before any tile has loaded.
	 * @param {Element}    area
	 * @param {Object}     config
	 * @param {() => void} onError
	 */
	function baseMap( area, config, onError ) {
		const map = L.map( area, { attributionControl: false } ).setView(
			[ 20, 0 ],
			2
		);
		let loaded = false;
		const tiles = L.tileLayer( config.tileUrl, { maxZoom: 19 } );
		tiles.on( 'tileload', () => {
			loaded = true;
		} );
		tiles.on( 'tileerror', () => {
			if ( ! loaded ) {
				onError();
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
		return map;
	}

	function start( root, area ) {
		const config = JSON.parse( root.getAttribute( 'data-perfdealer' ) );
		const map = baseMap( area, config, () =>
			root.dispatchEvent( new CustomEvent( 'perfdealer:maperror' ) )
		);
		const markers = L.layerGroup().addTo( map );
		let byId = {};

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
				map.setView(
					marker.getLatLng(),
					Math.max( map.getZoom(), START_ZOOM )
				);
				marker.openPopup();
			}
		} );
	}

	/**
	 * The editor's "Place on map" picker (SPEC F6): a draggable pin; a click places or moves it.
	 * options: tileUrl, tileAttribution, tileAttributionUrl, lat, lng (numbers or null),
	 * onPick( lat, lng ) on each click or drag end, onError().
	 * Returns { move( lat, lng ) } for the editor's typed coordinates.
	 * @param {Element} element
	 * @param {Object}  options
	 */
	function picker( element, options ) {
		const has =
			typeof options.lat === 'number' && typeof options.lng === 'number';
		const map = baseMap( element, options, options.onError );
		let pin = null;

		function report() {
			const at = pin.getLatLng();
			options.onPick(
				Number( at.lat.toFixed( 6 ) ),
				Number( at.lng.toFixed( 6 ) )
			);
		}

		function place( lat, lng ) {
			if ( pin ) {
				pin.setLatLng( [ lat, lng ] );
				return;
			}
			pin = L.marker( [ lat, lng ], { draggable: true } ).addTo( map );
			pin.on( 'dragend', report );
		}

		if ( has ) {
			place( options.lat, options.lng );
			map.setView( [ options.lat, options.lng ], 15 );
		}
		map.on( 'click', ( event ) => {
			place( event.latlng.lat, event.latlng.lng );
			report();
		} );
		return {
			move( lat, lng ) {
				place( lat, lng );
				map.setView( [ lat, lng ], Math.max( map.getZoom(), 15 ) );
			},
		};
	}

	start.picker = picker;
	window.perfdealerMap = start;
} )();
