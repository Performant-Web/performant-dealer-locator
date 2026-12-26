/**
 * The locator (SPEC F4): fetches the public dealer data once and runs the search rules in the browser.
 * The rules are pure functions at the top, exported for Jest; the DOM part is below. The server never ranks dealers.
 */

const EARTH_KM = 6371.0088;
const KM_PER_MILE = 1.609344;
const NEAREST = 3;
const MAP_START = 500;

function normalize( text ) {
	return String( text === undefined || text === null ? '' : text )
		.normalize( 'NFD' )
		.replace( /[̀-ͯ]/g, '' )
		.trim()
		.toLowerCase();
}

function compact( text ) {
	return normalize( text ).replace( /[\s-]/g, '' );
}

function isLocated( dealer ) {
	return typeof dealer.lat === 'number' && typeof dealer.lng === 'number';
}

// Great-circle distance in the unit ('km' or 'mi').
function distance( a, b, unit ) {
	const rad = Math.PI / 180;
	const dLat = ( b.lat - a.lat ) * rad;
	const dLng = ( b.lng - a.lng ) * rad;
	const h =
		Math.sin( dLat / 2 ) ** 2 +
		Math.cos( a.lat * rad ) *
			Math.cos( b.lat * rad ) *
			Math.sin( dLng / 2 ) ** 2;
	const km = 2 * EARTH_KM * Math.asin( Math.min( 1, Math.sqrt( h ) ) );
	return unit === 'mi' ? km / KM_PER_MILE : km;
}

function centre( dealers ) {
	const located = dealers.filter( isLocated );
	if ( ! located.length ) {
		return null;
	}
	const sum = ( key ) =>
		located.reduce( ( total, d ) => total + d[ key ], 0 );
	return {
		lat: sum( 'lat' ) / located.length,
		lng: sum( 'lng' ) / located.length,
	};
}

function prefixLength( a, b ) {
	let n = 0;
	while ( n < a.length && n < b.length && a[ n ] === b[ n ] ) {
		n++;
	}
	return n;
}

function byName( lang ) {
	return ( a, b ) =>
		String( a.name ).localeCompare( String( b.name ), lang || undefined );
}

// Narrow by categories. `limit` (the block's own) keeps dealers in any of them; then the
// visitor's `ticked` keep dealers in any of them, or in every one when `matchAll`.
function narrow( dealers, limit, ticked, matchAll ) {
	let set = dealers;
	if ( limit && limit.length ) {
		set = set.filter( ( d ) =>
			( d.categories || [] ).some( ( id ) => limit.includes( id ) )
		);
	}
	if ( ticked && ticked.length ) {
		const has = ( d, id ) => ( d.categories || [] ).includes( id );
		set = set.filter( ( d ) =>
			matchAll
				? ticked.every( ( id ) => has( d, id ) )
				: ticked.some( ( id ) => has( d, id ) )
		);
	}
	return set;
}

// Rules 1 to 5: the first that matches decides. Returns { dealers, origin }.
function match( dealers, query, countries ) {
	const q = normalize( query );
	const flat = compact( query );
	const withOrigin = ( found ) => ( {
		dealers: found,
		origin: centre( found ),
	} );

	if ( /\d/.test( q ) && q.split( /\s+/ ).length <= 2 && flat.length <= 10 ) {
		const lengths = dealers.map( ( d ) =>
			prefixLength( compact( d.postcode ), flat )
		);
		const best = Math.max( 0, ...lengths );
		if ( best >= 2 ) {
			return withOrigin(
				dealers.filter( ( d, i ) => lengths[ i ] === best )
			);
		}
	}
	if ( q.length >= 3 ) {
		const found = dealers.filter( ( d ) =>
			normalize( d.city ).startsWith( q )
		);
		if ( found.length ) {
			return withOrigin( found );
		}
	}
	let found = dealers.filter(
		( d ) => d.region && normalize( d.region ) === q
	);
	if ( ! found.length ) {
		found = dealers.filter(
			( d ) =>
				d.country &&
				( normalize( d.country ) === q ||
					normalize( ( countries || {} )[ d.country ] ) === q )
		);
	}
	if ( ! found.length && q.length >= 2 ) {
		found = dealers.filter( ( d ) => normalize( d.name ).includes( q ) );
	}
	return { dealers: found, origin: null };
}

// The whole search. `origin` (from the browser's position) skips the rules.
// Returns { items: [ { dealer, distance|null } ], total, fallback, found }.
function search( {
	dealers,
	countries,
	query,
	categories,
	limit,
	ticked,
	match: categoryMatch,
	radius,
	unit,
	origin,
	lang,
} ) {
	const chosen = ticked || categories || [];
	const matchAll = 'all' === categoryMatch;
	const set = narrow( dealers || [], limit, chosen, matchAll );
	if ( ! set.length && matchAll && chosen.length >= 2 ) {
		return {
			items: [],
			total: 0,
			fallback: false,
			found: false,
			noneAll: true,
		};
	}
	const sort = byName( lang );
	let matched;
	let from = origin || null;
	if ( origin ) {
		matched = [];
	} else if ( normalize( query ) === '' ) {
		matched = set.slice();
	} else {
		const result = match( set, query, countries );
		matched = result.dealers;
		from = result.origin;
	}
	if ( ! from ) {
		const sorted = matched.slice().sort( sort );
		return {
			items: sorted.map( ( dealer ) => ( { dealer, distance: null } ) ),
			total: sorted.length,
			fallback: false,
			found: sorted.length > 0,
		};
	}
	const near = set
		.filter( isLocated )
		.map( ( dealer ) => ( {
			dealer,
			distance: distance( from, dealer, unit ),
		} ) )
		.sort( ( a, b ) => a.distance - b.distance );
	const within = near.filter( ( item ) => item.distance <= radius );
	if ( ! within.length ) {
		const nearest = near.slice( 0, NEAREST );
		return {
			items: nearest,
			total: nearest.length,
			fallback: true,
			found: nearest.length > 0,
		};
	}
	const unlocated = matched
		.filter( ( d ) => ! isLocated( d ) )
		.sort( sort )
		.map( ( dealer ) => ( { dealer, distance: null } ) );
	const items = within.concat( unlocated );
	return { items, total: items.length, fallback: false, found: true };
}

// Rule 6: ask the site's /geocode only when the owner allows it, rules 1 to 5 found nothing
// and the query is 3 to 100 characters once its white space is tidied.
function wantsGeocode( addressSearch, query, found ) {
	const length = [
		...String( query || '' )
			.trim()
			.replace( /\s+/g, ' ' ),
	].length;
	return !! addressSearch && ! found && length >= 3 && length <= 100;
}

function formatDistance( value, unit, lang ) {
	const digits = value < 10 && value > 0 ? 1 : 0;
	const number = new Intl.NumberFormat( lang || undefined, {
		maximumFractionDigits: digits,
		minimumFractionDigits: 0,
	} );
	const rounded = digits
		? Math.round( value * 10 ) / 10
		: Math.round( value );
	return number.format( rounded ) + ' ' + unit;
}

function directionsUrl( template, d ) {
	return String( template )
		.replace( '{lat}', d.lat )
		.replace( '{lng}', d.lng );
}

function placeLine( d ) {
	return [ d.city, d.region, d.postcode ].filter( Boolean ).join( ' ' );
}

// What map.js draws for one located dealer; `number` is null before a search.
function mapEntry( d, number, context ) {
	const country = d.country
		? ( context.countries || {} )[ d.country ] || d.country
		: '';
	return {
		id: d.id,
		lat: d.lat,
		lng: d.lng,
		number,
		name: d.name,
		lines: [ d.address1, d.address2, placeLine( d ), country ].filter(
			Boolean
		),
		directions: directionsUrl( context.directions, d ),
		image: safeUrl( d.image || '' ),
		imageAlt: d.image_alt || '',
		fax: d.fax ? faxLine( context.labels, d.fax ) : '',
		description: d.description || '',
		categories: d.categories || [],
	};
}

function faxLine( labels, fax ) {
	return ( ( labels && labels.fax ) || '%s' ).replace( '%s', fax );
}

// The shown results: located dealers only, numbered by their place in the list.
function mapDealers( items, context ) {
	const out = [];
	items.forEach( ( item, i ) => {
		if ( isLocated( item.dealer ) ) {
			out.push( mapEntry( item.dealer, i + 1, context ) );
		}
	} );
	return out;
}

// Before a search: the first 500 located dealers by name, unnumbered.
function startDealers( dealers, context, lang ) {
	return ( dealers || [] )
		.filter( isLocated )
		.sort( byName( lang ) )
		.slice( 0, MAP_START )
		.map( ( d ) => mapEntry( d, null, context ) );
}

/* ---- The page ---- */

let dataPromise = null;

function loadData( endpoint ) {
	if ( ! dataPromise ) {
		dataPromise = fetch( endpoint, { credentials: 'omit' } )
			.then( ( response ) => {
				if ( ! response.ok ) {
					throw new Error( 'status ' + response.status );
				}
				return response.json();
			} )
			.catch( ( error ) => {
				dataPromise = null;
				throw error;
			} );
	}
	return dataPromise;
}

function el( tag, text, attrs ) {
	const node = document.createElement( tag );
	if ( text ) {
		node.textContent = text;
	}
	Object.keys( attrs || {} ).forEach( ( key ) =>
		node.setAttribute( key, attrs[ key ] )
	);
	return node;
}

function link( href, text ) {
	return el( 'a', text, { href } );
}

function safeUrl( url ) {
	return /^https?:\/\//i.test( url ) ? url : '';
}

// "Label: value" per defined custom field the dealer has; a link shows the label as its text (F11).
function customLines( d, data ) {
	const lines = [];
	( data.custom_fields || [] ).forEach( ( def ) => {
		const value = ( d.custom || {} )[ def.key ];
		if ( ! value ) {
			return;
		}
		if ( def.type === 'link' ) {
			if ( safeUrl( value ) ) {
				lines.push( [ link( safeUrl( value ), def.label ) ] );
			}
			return;
		}
		lines.push( [ document.createTextNode( def.label + ': ' + value ) ] );
	} );
	return lines;
}

// What each key of the result template holds for one result: the entry's own keys, plus the derived ones (F16).
function resultValues( item, config, data ) {
	const d = item.dealer;
	const lang = document.documentElement.lang;
	const hours = window.perfdealerHours;
	return {
		...d,
		website: safeUrl( d.website || '' ),
		country_name: d.country
			? ( data.countries || {} )[ d.country ] || d.country
			: '',
		place: placeLine( d ),
		distance:
			item.distance !== null
				? formatDistance( item.distance, config.unit, lang )
				: '',
		fax_line: d.fax ? faxLine( config.labels, d.fax ) : '',
		image: safeUrl( d.image || '' ),
		custom: customLines( d, data ),
		hours_state: hours
			? hours.badge( d, Date.now(), config.labels, lang )
			: null,
		hours_table: hours
			? hours.details( d, Date.now(), config.labels, lang )
			: null,
		directions: isLocated( d ) ? directionsUrl( config.directions, d ) : '',
		page: config.pageUrl ? config.pageUrl + encodeURIComponent( d.id ) : '',
	};
}

function isEmpty( value ) {
	return (
		value === null ||
		value === undefined ||
		value === false ||
		value === '' ||
		( Array.isArray( value ) && ! value.length )
	);
}

// The href for each data-perfdealer-link kind.
function linkHref( kind, values ) {
	const known = {
		phone: values.phone && 'tel:' + values.phone.replace( /[^0-9+]/g, '' ),
		email: values.email && 'mailto:' + values.email,
		website: values.website,
		directions: values.directions,
		page: values.page,
	};
	return known[ kind ] || '';
}

function fillNode( node, value, d ) {
	if ( Array.isArray( value ) ) {
		node.replaceChildren();
		value.forEach( ( nodes ) => {
			node.appendChild( el( 'br' ) );
			nodes.forEach( ( child ) => node.appendChild( child ) );
		} );
	} else if ( value && typeof value === 'object' && value.nodeType ) {
		node.replaceChildren( value );
	} else if ( node.tagName === 'IMG' ) {
		node.setAttribute( 'src', value );
		node.setAttribute( 'alt', d.image_alt || '' );
	} else if ( typeof value !== 'object' ) {
		node.textContent = String( value );
	}
}

// The v0.1 minimum for a page whose <template> is missing (a cache or minifier stripped it): name, address,
// distance and Directions, so the list still works.
function plainDealer( li, values, config ) {
	[
		values.name,
		values.address1,
		values.place,
		values.country_name,
		values.distance,
	]
		.filter( Boolean )
		.forEach( ( line, i ) => {
			if ( i ) {
				li.appendChild( el( 'br' ) );
			}
			li.appendChild( el( 'span', line ) );
		} );
	if ( values.directions ) {
		li.appendChild( link( values.directions, config.labels.directions ) );
	}
	return li;
}

// One result: the page's <template> cloned and filled. Text is set as text, never as HTML.
function renderDealer( item, config, data, template ) {
	const d = item.dealer;
	const values = resultValues( item, config, data );
	const li = el( 'li', '', { 'data-id': d.id } );
	if ( ! template ) {
		return plainDealer( li, values, config );
	}
	li.appendChild( template.content.cloneNode( true ) );
	li.querySelectorAll( '[data-perfdealer-if]' ).forEach( ( node ) => {
		node.hidden = isEmpty(
			values[ node.getAttribute( 'data-perfdealer-if' ) ]
		);
	} );
	li.querySelectorAll( '[data-perfdealer]' ).forEach( ( node ) => {
		const value = values[ node.getAttribute( 'data-perfdealer' ) ];
		if ( ! isEmpty( value ) ) {
			fillNode( node, value, d );
		}
	} );
	li.querySelectorAll( '[data-perfdealer-link]' ).forEach( ( node ) => {
		const href = linkHref(
			node.getAttribute( 'data-perfdealer-link' ),
			values
		);
		if ( href ) {
			node.setAttribute( 'href', href );
		} else {
			node.removeAttribute( 'href' );
		}
	} );
	return li;
}

let mapPromise = null;
let hoursPromise = null;

function loadScript( src ) {
	return new Promise( ( resolve, reject ) => {
		const script = document.createElement( 'script' );
		// Only an http(s) address from the page's own config is ever loaded as a script.
		script.src = safeUrl( src );
		script.onload = resolve;
		script.onerror = reject;
		document.head.appendChild( script );
	} );
}

// Leaflet and map.js, once per page for every locator, only when asked for.
function loadMap( urls ) {
	if ( ! mapPromise ) {
		const css = el( 'link', '', {
			rel: 'stylesheet',
			href: urls.leafletCss,
		} );
		document.head.appendChild( css );
		mapPromise = loadScript( urls.leafletJs )
			.then( () => loadScript( urls.mapJs ) )
			.catch( ( error ) => {
				mapPromise = null;
				throw error;
			} );
	}
	return mapPromise;
}

// hours.js, once per page, only when some dealer has weekly hours; results show without it if it fails.
function loadHours( data, url ) {
	if ( ! ( data.dealers || [] ).some( ( d ) => d.hours_week ) || ! url ) {
		return Promise.resolve();
	}
	hoursPromise = hoursPromise || loadScript( url ).catch( () => {} );
	return hoursPromise;
}

// The query the search box sent (F15): the fragment first, then the query string a no-JS form sends.
function readQuery( hash, query ) {
	const get = ( part ) =>
		(
			new URLSearchParams( ( part || '' ).replace( /^[#?]/, '' ) ).get(
				'perfdealer_q'
			) || ''
		).trim();
	return get( hash ) || get( query );
}

// Drop perfdealer_q from the address, so a reload does not search again.
function forgetQuery() {
	const url = new URL( window.location.href );
	const hash = new URLSearchParams( url.hash.slice( 1 ) );
	if (
		! url.searchParams.has( 'perfdealer_q' ) &&
		! hash.has( 'perfdealer_q' )
	) {
		return;
	}
	url.searchParams.delete( 'perfdealer_q' );
	hash.delete( 'perfdealer_q' );
	url.hash = hash.toString();
	window.history.replaceState( window.history.state, '', url.href );
}

function init( root ) {
	const form = root.querySelector( 'form' );
	const region = root.querySelector( '.perfdealer-results' );
	if ( ! form || ! region ) {
		return;
	}
	const config = JSON.parse( root.getAttribute( 'data-perfdealer' ) );
	const resultTpl = root.querySelector(
		'template.perfdealer-result-template'
	);
	const text = ( template, ...values ) =>
		values.reduce(
			( out, value, i ) =>
				out
					.replace( '%' + ( i + 1 ) + '$d', value )
					.replace( '%s', value ),
			template
		);
	const show = ( ...nodes ) => region.replaceChildren( ...nodes );
	let last = null;
	let runs = 0;

	const labels = config.labels;
	form.hidden = false;
	const mapButton = form.querySelector( '[data-action="map"]' );
	const area = root.querySelector( '.perfdealer-map' );
	const context = {
		directions: config.directions,
		labels: config.labels,
	};
	let mapStarted = false;
	let mapReady = false;
	let latest = null;
	let current = null;
	if ( mapButton && ( ! area || config.showMap === 'page' ) ) {
		mapButton.hidden = true;
	}

	function publish( dealers ) {
		latest = dealers;
		if ( mapReady ) {
			root.dispatchEvent(
				new CustomEvent( 'perfdealer:results', {
					detail: {
						dealers,
						directionsLabel: labels.directions,
						categories: context.categories || [],
					},
				} )
			);
		}
	}

	function addShowButtons() {
		root.querySelectorAll( '.perfdealer-results li[data-id]' ).forEach(
			( li ) => {
				const id = li.getAttribute( 'data-id' );
				const known =
					latest && latest.some( ( d ) => String( d.id ) === id );
				if ( ! known || li.querySelector( '.perfdealer-show' ) ) {
					return;
				}
				const button = el( 'button', labels.showOnMap, {
					type: 'button',
					class: 'perfdealer-show',
				} );
				button.addEventListener( 'click', () =>
					root.dispatchEvent(
						new CustomEvent( 'perfdealer:show', { detail: { id } } )
					)
				);
				li.appendChild( el( 'br' ) );
				li.appendChild( button );
			}
		);
	}

	function mapFailed() {
		mapReady = false;
		area.replaceChildren( el( 'p', labels.mapError ) );
	}

	// Draw the map: fetch the data first, so a map before any search holds the first dealers.
	function showMap() {
		if ( mapStarted || ! area ) {
			return;
		}
		mapStarted = true;
		area.hidden = false;
		area.setAttribute( 'role', 'region' );
		area.setAttribute( 'aria-label', labels.map );
		if ( mapButton ) {
			mapButton.hidden = true;
		}
		Promise.all( [
			loadMap( config.map ),
			loadData( config.endpoint ).catch( () => null ),
		] )
			.then( ( [ , data ] ) => {
				window.perfdealerMap( root, area );
				root.addEventListener( 'perfdealer:maperror', mapFailed );
				root.addEventListener( 'perfdealer:current', ( event ) => {
					if ( current ) {
						current.classList.remove( 'is-current' );
						current.removeAttribute( 'aria-current' );
					}
					current = root.querySelector(
						'.perfdealer-results li[data-id="' +
							event.detail.id +
							'"]'
					);
					if ( current ) {
						current.classList.add( 'is-current' );
						current.setAttribute( 'aria-current', 'true' );
					}
				} );
				mapReady = true;
				context.countries = data && data.countries;
				context.categories = data && data.categories;
				publish(
					latest ||
						startDealers(
							data && data.dealers,
							context,
							document.documentElement.lang
						)
				);
				addShowButtons();
			} )
			.catch( mapFailed );
	}

	function radiusValue() {
		return parseInt( form.elements.radius.value, 10 ) || config.radius;
	}

	function find( data, query, origin ) {
		const categories = Array.from(
			form.querySelectorAll( 'input[name="categories[]"]:checked' )
		).map( ( box ) => parseInt( box.value, 10 ) );
		return search( {
			dealers: data.dealers || [],
			countries: data.countries,
			query,
			limit: config.categories,
			ticked: categories,
			match: config.categoryMatch,
			radius: radiusValue(),
			unit: config.unit,
			origin,
			lang: document.documentElement.lang,
		} );
	}

	// One request per pressed search; answers to `{ lat, lng }` or null on any miss or failure.
	function geocode( query ) {
		const url =
			config.geocodeUrl +
			( config.geocodeUrl.indexOf( '?' ) < 0 ? '?' : '&' ) +
			'q=' +
			encodeURIComponent( query );
		return fetch( url, { credentials: 'omit' } )
			.then( ( response ) => ( response.ok ? response.json() : null ) )
			.then( ( answer ) =>
				answer && answer.found
					? { lat: Number( answer.lat ), lng: Number( answer.lng ) }
					: null
			)
			.catch( () => null );
	}

	function render( data, query, origin ) {
		const result = find( data, query, origin );
		if ( result.noneAll ) {
			show( el( 'p', text( labels.none_all ) ) );
			return;
		}
		if ( ! result.found ) {
			show( el( 'p', text( labels.not_found, query ) ) );
			return;
		}
		const radius = radiusValue();
		const shown = result.items.slice( 0, config.results );
		const nodes = [];
		if ( result.fallback ) {
			nodes.push(
				el(
					'p',
					text( labels.none_within, radius + ' ' + config.unit )
				)
			);
		}
		const list = el( 'ol', '', { class: 'perfdealer-list' } );
		shown.forEach( ( item ) =>
			list.appendChild( renderDealer( item, config, data, resultTpl ) )
		);
		nodes.push( list );
		if ( result.total > shown.length ) {
			nodes.push(
				el( 'p', text( labels.showing, shown.length, result.total ) )
			);
		}
		show( ...nodes );
		context.countries = data.countries;
		context.categories = data.categories;
		publish( mapDealers( shown, context ) );
		addShowButtons();
	}

	function position() {
		return new Promise( ( resolve ) => {
			if ( ! navigator.geolocation ) {
				resolve( null );
				return;
			}
			navigator.geolocation.getCurrentPosition(
				( p ) =>
					resolve( {
						lat: p.coords.latitude,
						lng: p.coords.longitude,
					} ),
				() => resolve( null ),
				{ timeout: 10000 }
			);
		} );
	}

	// A newer search started before the geocoder answers wins; the older answer is dropped.
	function searchOrGeocode( data, query, ticket ) {
		const found = find( data, query, null ).found;
		if ( ! wantsGeocode( config.addressSearch, query, found ) ) {
			render( data, query, null );
			return;
		}
		region.setAttribute( 'aria-busy', 'true' );
		geocode( query ).then( ( point ) => {
			if ( ticket !== runs ) {
				return;
			}
			region.removeAttribute( 'aria-busy' );
			render( data, query, point );
		} );
	}

	function run( action ) {
		last = action;
		const ticket = ++runs;
		region.removeAttribute( 'aria-busy' );
		show( el( 'p', labels.loading ) );
		const here = action === 'locate' ? position() : Promise.resolve( null );
		Promise.all( [
			loadData( config.endpoint ).then(
				( data ) =>
					loadHours( data, config.hoursJs ).then( () => ( {
						data,
					} ) ),
				() => ( { data: null } )
			),
			here,
		] ).then( ( [ loaded, origin ] ) => {
			if ( ticket !== runs ) {
				return;
			}
			if ( ! loaded.data ) {
				const retry = el( 'button', labels.retry, { type: 'button' } );
				retry.addEventListener( 'click', () => run( last ) );
				show( el( 'p', labels.load_failed ), retry );
			} else if ( action === 'locate' && ! origin ) {
				show( el( 'p', labels.no_location ) );
			} else if ( action === 'search' ) {
				searchOrGeocode( loaded.data, form.elements.q.value, ticket );
			} else {
				render( loaded.data, form.elements.q.value, origin );
			}
		} );
	}

	const warm = () => loadData( config.endpoint ).catch( () => {} );
	form.addEventListener( 'focusin', warm, { once: true } );
	form.addEventListener( 'submit', ( event ) => {
		event.preventDefault();
		run( 'search' );
	} );
	if ( mapButton ) {
		mapButton.addEventListener( 'click', showMap );
	}
	if ( area && config.showMap === 'page' ) {
		if ( ! window.IntersectionObserver ) {
			showMap();
		} else {
			const watcher = new window.IntersectionObserver( ( entries ) => {
				if ( entries.some( ( entry ) => entry.isIntersecting ) ) {
					watcher.disconnect();
					showMap();
				}
			} );
			watcher.observe( root );
		}
	}
	form.querySelector( '[data-action="locate"]' ).addEventListener(
		'click',
		() => run( 'locate' )
	);
	return ( query ) => {
		form.elements.q.value = query;
		run( 'search' );
	};
}

if ( typeof document !== 'undefined' ) {
	const starts = Array.from(
		document.querySelectorAll( '.perfdealer-locator[data-perfdealer]' ),
		init
	).filter( Boolean );
	// Only the first locator on the page takes the search box's query (F15).
	const takeQuery = () => {
		const query = readQuery( window.location.hash, window.location.search );
		forgetQuery();
		if ( query && starts.length ) {
			starts[ 0 ]( query );
		}
	};
	takeQuery();
	window.addEventListener( 'hashchange', takeQuery );
}

if ( typeof module !== 'undefined' ) {
	module.exports = {
		normalize,
		compact,
		distance,
		centre,
		match,
		search,
		wantsGeocode,
		formatDistance,
		mapDealers,
		startDealers,
		readQuery,
		renderDealer,
	};
}
