/**
 * Clusters for the visitor's map (SPEC F13). Loaded by map.js only when more than 50 located dealers are drawn.
 * `group` is a pure function (tested in node); `create` draws with Leaflet.
 */
( function () {
	'use strict';

	/**
	 * Group points on a square grid: a cell with two or more points is a cluster at their mean, a cell with one is single.
	 * The result does not depend on the order of `points`.
	 * @param {{id:number,x:number,y:number}[]} points Pixel positions at the current zoom.
	 * @param {number}                          radius Cell size in pixels.
	 * @return {{clusters:{ids:number[],x:number,y:number}[],singles:number[]}} The groups.
	 */
	function group( points, radius ) {
		const cells = new Map();
		points
			.slice()
			.sort( ( a, b ) => a.id - b.id )
			.forEach( ( p ) => {
				const key =
					Math.floor( p.x / radius ) + ':' + Math.floor( p.y / radius );
				if ( ! cells.has( key ) ) {
					cells.set( key, [] );
				}
				cells.get( key ).push( p );
			} );
		const clusters = [];
		const singles = [];
		cells.forEach( ( cell ) => {
			if ( cell.length === 1 ) {
				singles.push( cell[ 0 ].id );
				return;
			}
			clusters.push( {
				ids: cell.map( ( p ) => p.id ),
				x: cell.reduce( ( sum, p ) => sum + p.x, 0 ) / cell.length,
				y: cell.reduce( ( sum, p ) => sum + p.y, 0 ) / cell.length,
			} );
		} );
		clusters.sort( ( a, b ) => a.ids[ 0 ] - b.ids[ 0 ] );
		singles.sort( ( a, b ) => a - b );
		return { clusters, singles };
	}

	/**
	 * Draw `entries` ({ id, marker }) into `layer`, regrouped on each zoom.
	 * options: radius (pixels), label( n ) for a cluster's accessible name.
	 * Returns { draw( entries ), zoomFor( id ) }: the lowest zoom at which a dealer is not in a cluster.
	 * @param {Object} map
	 * @param {Object} layer
	 * @param {Object} options
	 */
	function create( map, layer, options ) {
		const L = window.L;
		let entries = [];
		let active = false;

		function pointsAt( zoom ) {
			return entries.map( ( e ) => {
				const at = map.project( e.marker.getLatLng(), zoom );
				return { id: e.id, x: at.x, y: at.y };
			} );
		}

		function render() {
			if ( ! active ) {
				return;
			}
			layer.clearLayers();
			const zoom = map.getZoom();
			// At the maximum zoom nothing is clustered, so dealers at one point are each reachable.
			const grouped =
				zoom >= map.getMaxZoom()
					? { clusters: [], singles: entries.map( ( e ) => e.id ) }
					: group( pointsAt( zoom ), options.radius );
			const byId = {};
			entries.forEach( ( e ) => {
				byId[ e.id ] = e.marker;
			} );
			grouped.singles.forEach( ( id ) => byId[ id ].addTo( layer ) );
			grouped.clusters.forEach( ( c ) => {
				const at = map.unproject( L.point( c.x, c.y ), zoom );
				const label = options.label( c.ids.length );
				const marker = L.marker( at, {
					keyboard: true,
					icon: L.divIcon( {
						className: 'perfdealer-cluster',
						html: '<span aria-hidden="true">' + c.ids.length + '</span>',
						iconSize: [ 36, 36 ],
					} ),
				} );
				marker.on( 'add', () => {
					const el = marker.getElement();
					el.setAttribute( 'role', 'button' );
					el.setAttribute( 'aria-label', label );
				} );
				const open = () =>
					map.fitBounds(
						c.ids.map( ( id ) => byId[ id ].getLatLng() ),
						{ padding: [ 24, 24 ] }
					);
				marker.on( 'click', open );
				// Leaflet only turns Enter into a popup, so a cluster handles it itself.
				marker.on( 'keypress', ( e ) => {
					if ( e.originalEvent.keyCode === 13 ) {
						open();
					}
				} );
				marker.addTo( layer );
			} );
		}

		map.on( 'zoomend', render );

		return {
			draw( next ) {
				entries = next;
				active = true;
				render();
			},
			off() {
				active = false;
				entries = [];
			},
			render,
			zoomFor( id ) {
				const max = map.getMaxZoom();
				for ( let z = map.getZoom(); z < max; z++ ) {
					if ( group( pointsAt( z ), options.radius ).singles.includes( id ) ) {
						return z;
					}
				}
				return max;
			},
		};
	}

	const api = { group, create };
	if ( typeof module !== 'undefined' ) {
		module.exports = api;
	} else if ( typeof window !== 'undefined' ) {
		window.perfdealerCluster = api;
	}
} )();
