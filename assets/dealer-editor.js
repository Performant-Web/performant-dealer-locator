/* The dealer editor: the image row (WordPress's own media dialog), "Find on map" (one geocoder lookup per click, through POST /geocode-dealer) and "Place on map" (the picker, loaded on its press). Vanilla JS, no build. */
( function () {
	const choose = document.getElementById( 'perfdealer-image-choose' );
	const remove = document.getElementById( 'perfdealer-image-remove' );
	const input = document.getElementById( 'perfdealer_image' );
	const preview = document.getElementById( 'perfdealer-image-preview' );
	if ( ! choose || ! remove || ! input || ! preview || ! window.wp || ! window.wp.media ) {
		return;
	}
	let frame = null;
	choose.addEventListener( 'click', function () {
		if ( ! frame ) {
			frame = window.wp.media( {
				library: { type: 'image' },
				multiple: false,
			} );
			frame.on( 'select', function () {
				const item = frame.state().get( 'selection' ).first().toJSON();
				const size = item.sizes && item.sizes.medium ? item.sizes.medium : item;
				const img = document.createElement( 'img' );
				img.src = size.url;
				img.alt = item.alt || '';
				preview.replaceChildren( img );
				input.value = item.id;
				remove.hidden = false;
			} );
		}
		frame.open();
	} );
	remove.addEventListener( 'click', function () {
		input.value = '';
		preview.replaceChildren();
		remove.hidden = true;
	} );
} )();

( function () {
	const button = document.getElementById( 'perfdealer-find-on-map' );
	const status = document.getElementById( 'perfdealer-find-status' );
	const source = document.getElementById( 'perfdealer_geo_source' );
	const lat = document.getElementById( 'perfdealer_lat' );
	const lng = document.getElementById( 'perfdealer_lng' );
	if (
		! button ||
		! status ||
		! source ||
		! lat ||
		! lng ||
		! window.wp ||
		! window.wp.apiFetch
	) {
		return;
	}
	const names = [
		'address1',
		'address2',
		'city',
		'region',
		'postcode',
		'country',
	];

	function value( name ) {
		const el = document.getElementById( 'perfdealer_' + name );
		return el ? el.value : '';
	}

	[ lat, lng ].forEach( function ( el ) {
		el.addEventListener( 'input', function () {
			source.value = '';
		} );
	} );

	button.addEventListener( 'click', function () {
		const data = {};
		names.forEach( function ( name ) {
			data[ name ] = value( name );
		} );
		button.disabled = true;
		status.textContent = '';
		window.wp
			.apiFetch( {
				path: '/performant-dealers/v1/geocode-dealer',
				method: 'POST',
				data,
			} )
			.then( function ( res ) {
				if ( res && res.found ) {
					lat.value = String( res.lat );
					lng.value = String( res.lng );
					source.value = 'lookup';
					status.textContent = '';
					// The fields are set without an input event, so an open picker hears of the point here (#90).
					document.dispatchEvent(
						new CustomEvent( 'perfdealer:found', {
							detail: { lat: res.lat, lng: res.lng },
						} )
					);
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
} )();

// "Place on map": Leaflet and map.js load only on the press, so the admin contacts no tile host before it.
( function () {
	const button = document.getElementById( 'perfdealer-place-on-map' );
	const area = document.getElementById( 'perfdealer-picker' );
	const status = document.getElementById( 'perfdealer-picker-status' );
	const lat = document.getElementById( 'perfdealer_lat' );
	const lng = document.getElementById( 'perfdealer_lng' );
	const config = window.perfdealerEditor;
	if ( ! button || ! area || ! status || ! lat || ! lng || ! config ) {
		return;
	}
	let loading = null;
	let picker = null;

	function loadScript( src ) {
		return new Promise( function ( resolve, reject ) {
			const script = document.createElement( 'script' );
			script.src = src;
			script.onload = resolve;
			script.onerror = reject;
			document.head.appendChild( script );
		} );
	}

	function load() {
		if ( ! loading ) {
			const css = document.createElement( 'link' );
			css.rel = 'stylesheet';
			css.href = config.leafletCss;
			document.head.appendChild( css );
			loading = loadScript( config.leafletJs )
				.then( function () {
					return loadScript( config.mapJs );
				} )
				.catch( function ( error ) {
					loading = null;
					throw error;
				} );
		}
		return loading;
	}

	function number( el, limit ) {
		const text = el.value.trim();
		const n = Number( text );
		return text !== '' && isFinite( n ) && Math.abs( n ) <= limit
			? n
			: null;
	}

	let writing = false;

	function write( el, value ) {
		writing = true;
		el.value = String( value );
		el.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		el.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		writing = false;
	}

	function fail() {
		status.textContent = config.labels.error;
	}

	function typed() {
		const a = number( lat, 90 );
		const b = number( lng, 180 );
		if ( ! writing && picker && a !== null && b !== null ) {
			picker.move( a, b );
		}
	}

	button.addEventListener( 'click', function () {
		area.hidden = false;
		if ( picker ) {
			return;
		}
		status.textContent =
			number( lat, 90 ) !== null && number( lng, 180 ) !== null
				? ''
				: config.labels.hint;
		load()
			.then( function () {
				if ( picker ) {
					return;
				}
				// Read the fields now, not on the press: a "Find on map" that finished while Leaflet loaded is kept.
				const a = number( lat, 90 );
				const b = number( lng, 180 );
				const has = a !== null && b !== null;
				picker = window.perfdealerMap.picker( area, {
					tileUrl: config.tileUrl,
					tileAttribution: config.tileAttribution,
					tileAttributionUrl: config.tileAttributionUrl,
					lat: has ? a : null,
					lng: has ? b : null,
					onError: fail,
					onPick( la, ln ) {
						status.textContent = '';
						write( lat, la );
						write( lng, ln );
					},
				} );
			} )
			.catch( fail );
	} );

	[ lat, lng ].forEach( function ( el ) {
		el.addEventListener( 'input', typed );
	} );

	// "Find on map" writes the fields without input events; an open picker moves its pin and re-centres (#90).
	document.addEventListener( 'perfdealer:found', function ( event ) {
		if ( picker ) {
			picker.move( event.detail.lat, event.detail.lng );
		}
	} );
} )();

/* Opening hours rows (F10): "Add interval", "Add date" and "Remove". The server checks every rule. */
( function () {
	const box = document.getElementById( 'perfdealer-special-dates' );
	const addDate = document.getElementById( 'perfdealer-add-date' );
	const tplDate = document.getElementById( 'perfdealer-special-template' );
	const tplInterval = document.getElementById( 'perfdealer-interval-template' );
	if ( ! box || ! addDate || ! tplDate || ! tplInterval ) {
		return;
	}
	let nextDate = box.children.length;

	function fresh( template, replacements ) {
		let html = template.innerHTML;
		Object.keys( replacements ).forEach( function ( key ) {
			html = html.split( key ).join( replacements[ key ] );
		} );
		const holder = document.createElement( 'div' );
		holder.innerHTML = html;
		return holder.firstElementChild;
	}

	function refresh() {
		addDate.disabled = box.children.length >= Number( box.dataset.max );
		document.querySelectorAll( '.perfdealer-hours-intervals' ).forEach( function ( day ) {
			const rows = day.querySelectorAll( '.perfdealer-interval' ).length;
			day.querySelector( '.perfdealer-add-interval' ).disabled = rows >= Number( day.dataset.max );
		} );
	}

	document.addEventListener( 'click', function ( event ) {
		const target = event.target;
		if ( ! ( target instanceof Element ) ) {
			return;
		}
		if ( target.classList.contains( 'perfdealer-add-interval' ) ) {
			const day = target.closest( '.perfdealer-hours-intervals' );
			if ( day.querySelectorAll( '.perfdealer-interval' ).length >= Number( day.dataset.max ) ) {
				return;
			}
			const name = day.dataset.name + '[' + Date.now() + ']';
			const row = fresh( tplInterval, {} );
			row.querySelectorAll( 'input' ).forEach( function ( input ) {
				input.name = name + ( input.name.slice( -6 ) === '[from]' ? '[from]' : '[to]' );
			} );
			day.insertBefore( row, target );
			day.querySelector( '.perfdealer-hours-closed' ).checked = false;
		} else if ( target.classList.contains( 'perfdealer-remove' ) ) {
			target.closest( '.perfdealer-interval' ).remove();
		} else if ( target.classList.contains( 'perfdealer-remove-date' ) ) {
			target.closest( '.perfdealer-special-row' ).remove();
		} else if ( target === addDate ) {
			box.appendChild( fresh( tplDate, { __d__: nextDate++ } ) );
		}
		refresh();
	} );
	refresh();
} )();
