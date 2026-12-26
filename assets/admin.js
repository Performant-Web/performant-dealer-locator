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
				clusters: form.elements.clusters.checked,
				tile_url: form.elements.tile_url.value,
				tile_attribution: form.elements.tile_attribution.value,
				tile_attribution_url: form.elements.tile_attribution_url.value,
				address_search: form.elements.address_search.checked,
				countries: Array.prototype.map.call( form.elements.countries.selectedOptions, function ( o ) { return o.value; } ),
				geocoder_url: form.elements.geocoder_url.value,
				dealer_pages: form.elements.dealer_pages.checked,
				pages_base: form.elements.pages_base.value,
				locator_page: form.elements.locator_page.value,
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

	var copy = document.getElementById( 'perfdealer-copy' );
	var box = document.getElementById( 'perfdealer-diagnostics' );
	if ( copy && box ) {
		copy.hidden = false;
		copy.addEventListener( 'click', function () {
			var done = function () {
				document.getElementById( 'perfdealer-copy-result' ).textContent = cfg.i18n.copied;
			};
			var fallback = function () {
				box.select();
				if ( document.execCommand( 'copy' ) ) {
					done();
				}
			};
			if ( navigator.clipboard && navigator.clipboard.writeText ) {
				navigator.clipboard.writeText( box.value ).then( done, fallback );
			} else {
				fallback();
			}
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
	// "Look up missing locations" (SPEC F5 use 2), on the Dealers tab and in the import report.
	function lookupFmt( text, args ) {
		return text.replace( /%(\d)\$s/g, function ( m, n ) { return String( args[ n - 1 ] ); } );
	}
	function lookupLine( text ) {
		var p = document.createElement( 'p' );
		p.textContent = text;
		return p;
	}
	function lookupBox( box ) {
		var t = cfg.i18n.lookup;
		var start = box.querySelector( '[data-perfdealer-lookup]' );
		var out = box.querySelector( '[role="status"]' );
		var timer = null;
		var bar = document.createElement( 'progress' );
		var text = lookupLine( '' );
		var cancel = document.createElement( 'button' );
		cancel.type = 'button';
		cancel.className = 'button';
		cancel.textContent = t.cancel;
		cancel.addEventListener( 'click', function () {
			cancel.disabled = true;
			send( '/jobs/cancel' );
		} );

		function show( done, total ) {
			bar.max = total || 1;
			bar.value = done;
			text.textContent = lookupFmt( t.progress, [ done, total ] );
			if ( ! out.contains( bar ) ) {
				cancel.disabled = false;
				out.replaceChildren( bar, text, cancel );
			}
		}
		function result( r ) {
			var kids = [ lookupLine( lookupFmt( t.result, [ r.found, r.failed ] ) ) ];
			if ( r.remain > 0 ) { kids.push( lookupLine( lookupFmt( t.remain, [ r.remain ] ) ) ); }
			if ( r.stopped && t[ r.stopped ] ) { kids.push( lookupLine( t[ r.stopped ] ) ); }
			out.replaceChildren.apply( out, kids );
			start.hidden = r.remain < 1;
		}
		function tick() {
			fetch( cfg.root + '/status', { credentials: 'same-origin', headers: { 'X-WP-Nonce': cfg.nonce } } )
				.then( function ( res ) { return res.json(); } )
				.then( function ( st ) {
					var job = st.jobs.lookup;
					if ( job.running ) {
						show( job.progress.done, job.progress.total );
						return;
					}
					clearInterval( timer );
					timer = null;
					start.disabled = !! st.busy;
					if ( st.lookup && out.contains( bar ) ) { result( st.lookup ); }
				} ).catch( function () {} );
		}
		function watch() {
			start.disabled = true;
			if ( ! timer ) { timer = setInterval( tick, 2000 ); }
			tick();
		}

		start.addEventListener( 'click', function () {
			start.disabled = true;
			send( '/lookup' ).then( function ( r ) {
				if ( ! r.ok ) {
					out.replaceChildren( lookupLine( r.data && r.data.code === 'perfdealer_busy' ? t.conflict : ( ( r.data && r.data.message ) || t.network ) ) );
					return;
				}
				if ( ! r.data.started ) {
					result( { found: 0, failed: 0, remain: 0 } );
					return;
				}
				show( 0, r.data.total );
				watch();
			} ).catch( function () {
				start.disabled = false;
				out.replaceChildren( lookupLine( t.network ) );
			} );
		} );
		// A run started elsewhere, or before a reload, is followed; another job keeps the button off.
		fetch( cfg.root + '/status', { credentials: 'same-origin', headers: { 'X-WP-Nonce': cfg.nonce } } )
			.then( function ( res ) { return res.json(); } )
			.then( function ( st ) {
				if ( st.jobs.lookup.running ) {
					show( st.jobs.lookup.progress.done, st.jobs.lookup.progress.total );
					watch();
				} else {
					start.disabled = !! st.busy;
				}
			} ).catch( function () {} );
	}
	// The same box, built for the import report.
	function newLookupBox() {
		var box = document.createElement( 'div' );
		var p = document.createElement( 'p' );
		var b = document.createElement( 'button' );
		var out = document.createElement( 'div' );
		b.type = 'button';
		b.className = 'button';
		b.textContent = cfg.i18n.lookup.button;
		b.setAttribute( 'data-perfdealer-lookup', '1' );
		out.setAttribute( 'role', 'status' );
		p.appendChild( b );
		box.append( p, out );
		lookupBox( box );
		return box;
	}
	var dealersLookup = document.getElementById( 'perfdealer-lookup' );
	if ( dealersLookup && dealersLookup.querySelector( '[data-perfdealer-lookup]' ) ) {
		lookupBox( dealersLookup );
	}

	// The Import and export tab (SPEC F2, F3): the server prints the controls, this drives the steps.
	var dataEl = document.getElementById( 'perfdealer-import-data' );
	if ( dataEl ) {
		importTab( JSON.parse( dataEl.textContent ), cfg.i18n.import );
	}

	function importTab( data, t ) {
		var upload = document.getElementById( 'perfdealer-upload' );
		var fileInput = document.getElementById( 'perfdealer-file' );
		var steps = document.getElementById( 'perfdealer-steps' );
		var notice = document.getElementById( 'perfdealer-import-notice' );
		var exportBtn = document.getElementById( 'perfdealer-export-start' );
		var exportNotice = document.getElementById( 'perfdealer-export-notice' );
		var file = '';
		var timer = null;

		function fmt( text, args ) {
			return text.replace( /%(\d)\$s/g, function ( m, n ) { return String( args[ n - 1 ] ); } );
		}
		function el( tag, text, attrs, kids ) {
			var node = document.createElement( tag );
			if ( text ) { node.textContent = text; }
			Object.keys( attrs || {} ).forEach( function ( k ) { node.setAttribute( k, attrs[ k ] ); } );
			( kids || [] ).forEach( function ( kid ) { node.appendChild( kid ); } );
			return node;
		}
		function table( head, rows ) {
			var tr = el( 'tr', '', {}, head.map( function ( h ) { return el( 'th', h, { scope: 'col' } ); } ) );
			return el( 'table', '', { 'class': 'widefat striped', style: 'max-width:50em' }, [
				el( 'thead', '', {}, [ tr ] ),
				el( 'tbody', '', {}, rows.map( function ( r ) {
					return el( 'tr', '', {}, r.map( function ( c ) { return el( 'td', String( c ) ); } ) );
				} ) ),
			] );
		}
		function button( label, onClick, primary ) {
			var b = el( 'button', label, { type: 'button', 'class': 'button' + ( primary ? ' button-primary' : '' ) } );
			b.addEventListener( 'click', onClick );
			return b;
		}
		function get( path ) {
			return fetch( cfg.root + path, { credentials: 'same-origin', headers: { 'X-WP-Nonce': cfg.nonce } } )
				.then( function ( res ) { return res.json(); } );
		}
		function setBusy( busy ) {
			document.querySelectorAll( '[data-perfdealer-start]' ).forEach( function ( b ) { b.disabled = busy; } );
		}
		function cancel() {
			send( '/jobs/cancel' );
		}
		function say( where, text, withCancel ) {
			where.replaceChildren( el( 'p', text ) );
			if ( withCancel ) { where.appendChild( button( t.cancel, cancel ) ); }
		}
		function failed( where, r ) {
			if ( r && r.data && r.data.code === 'perfdealer_busy' ) {
				setBusy( true );
				say( where, t.busy, true );
				return;
			}
			say( where, ( r && r.data && r.data.message ) || t.network );
		}
		function stop() {
			if ( timer ) { clearInterval( timer ); timer = null; }
		}
		// Poll GET /status every 2 seconds until the job is done, then call finish( status ).
		function watch( job, show, finish ) {
			stop();
			setBusy( true );
			function tick() {
				get( '/status' ).then( function ( st ) {
					var j = st.jobs[ job ];
					if ( j.running ) {
						show( j.progress );
						return;
					}
					stop();
					setBusy( false );
					finish( st );
				} ).catch( function () {} );
			}
			timer = setInterval( tick, 2000 );
			tick();
		}
		function progress( where, text, done, total ) {
			where.replaceChildren(
				el( 'p', '', {}, [ el( 'progress', '', { max: total || 1, value: done, 'aria-label': text } ) ] ),
				el( 'p', text )
			);
		}

		// Step 1: upload.
		function clearInvalid() {
			notice.replaceChildren();
			fileInput.removeAttribute( 'aria-invalid' );
			fileInput.removeAttribute( 'aria-describedby' );
		}
		function step1() {
			stop();
			upload.hidden = false;
			steps.replaceChildren();
			clearInvalid();
			setBusy( false );
		}
		upload.addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			clearInvalid();
			var body = new FormData();
			if ( fileInput.files.length ) { body.append( 'file', fileInput.files[ 0 ] ); }
			fetch( cfg.root + '/import', { method: 'POST', credentials: 'same-origin', headers: { 'X-WP-Nonce': cfg.nonce }, body: body } )
				.then( function ( res ) {
					return res.json().catch( function () { return {}; } ).then( function ( d ) { return { ok: res.ok, data: d }; } );
				} ).then( function ( r ) {
					if ( r.ok ) {
						file = r.data.file;
						step2( r.data.columns, r.data.fields );
						return;
					}
					var p = el( 'p', ( r.data && r.data.message ) || t.network, { id: 'perfdealer-file-error', 'class': 'perfdealer-error', style: 'color:#d63638' } );
					notice.replaceChildren( p );
					fileInput.setAttribute( 'aria-invalid', 'true' );
					fileInput.setAttribute( 'aria-describedby', p.id );
					fileInput.focus();
				} ).catch( function () { say( notice, t.network ); } );
		} );

		// Step 2: the mapping. A field can be used by one column only.
		function step2( columns, fields ) {
			upload.hidden = true;
			var selects = [];
			var rows = columns.map( function ( col, i ) {
				var select = el( 'select', '', { 'aria-label': col.header } );
				select.appendChild( el( 'option', t.dont, { value: '' } ) );
				fields.forEach( function ( f ) { select.appendChild( el( 'option', f, { value: f } ) ); } );
				select.value = col.field || '';
				var note = el( 'span', '', { 'class': 'description', role: 'status' } );
				select.addEventListener( 'change', function () {
					note.textContent = '';
					selects.forEach( function ( other, j ) {
						if ( j !== i && select.value && other.select.value === select.value ) {
							other.select.value = '';
							note.textContent = fmt( t.moved, [ j + 1 ] );
						}
					} );
				} );
				selects.push( { select: select } );
				return el( 'tr', '', {}, [ el( 'td', col.header ), el( 'td', '', {}, [ select, document.createTextNode( ' ' ), note ] ) ] );
			} );
			var grid = el( 'table', '', { 'class': 'widefat striped', style: 'max-width:50em' }, [
				el( 'thead', '', {}, [ el( 'tr', '', {}, [ el( 'th', t.column, { scope: 'col' } ), el( 'th', t.field, { scope: 'col' } ) ] ) ] ),
				el( 'tbody', '', {}, rows ),
			] );
			var out = el( 'div' );
			var go = button( t.check, function () {
				var mapping = {};
				selects.forEach( function ( s, i ) { mapping[ i ] = s.select.value; } );
				send( '/import/dry-run', { file: file, mapping: mapping } ).then( function ( r ) {
					if ( ! r.ok ) { failed( out, r ); return; }
					step3();
				} ).catch( function () { say( out, t.network ); } );
			}, true );
			go.setAttribute( 'data-perfdealer-start', '1' );
			steps.replaceChildren( grid, el( 'p', '', {}, [ go, document.createTextNode( ' ' ), button( t.another, step1 ) ] ), out );
		}

		// Step 3: the dry run.
		function step3() {
			var out = el( 'div', '', { role: 'status' } );
			steps.replaceChildren( out );
			watch( 'import', function ( p ) { progress( out, fmt( t.checking, [ p.done, p.total ] ), p.done, p.total ); }, function ( st ) {
				if ( st.import ) { dryReport( st.import ); }
			} );
		}
		function lists( r ) {
			var kids = [];
			var warn = ( r.warning_rows || [] ).map( function ( w ) { return [ w.line, w.message ]; } )
				.concat( ( r.duplicates || [] ).map( function ( l ) { return [ l, fmt( t.duplicate, [ l ] ) ]; } ) ).slice( 0, 100 );
			if ( r.skipped_rows && r.skipped_rows.length ) {
				kids.push( el( 'h3', t.skipped_h ), table( [ t.line, t.reason ], r.skipped_rows.map( function ( s ) { return [ s.line, s.reason ]; } ) ) );
			}
			if ( warn.length ) {
				kids.push( el( 'h3', t.warnings_h ), table( [ t.line, t.message ], warn ) );
			}
			return kids;
		}
		function dryReport( r ) {
			var kids = [ el( 'p', fmt( t.dry, [ r.added, r.updated, r.unchanged, r.skipped ] ) + ( r.warnings + r.duplicates.length > 0 ? ', ' + fmt( t.warnings, [ r.warnings + r.duplicates.length ] ) : '' ), { role: 'status' } ) ];
			var box = el( 'input', '', { type: 'checkbox', id: 'perfdealer-delete-missing' } );
			if ( r.has_key_column ) {
				kids.push( el( 'p', '', {}, [ el( 'label', '', { 'for': box.id }, [ box, document.createTextNode( ' ' + t.remove ) ] ), el( 'br' ), el( 'span', fmt( t.not_in, [ r.not_in_file || 0 ] ), { 'class': 'description' } ) ] ) );
			}
			var nothing = r.added + r.updated === 0;
			var go = button( t.import, function () {
				send( '/import/run', { delete_missing: box.checked } ).then( function ( res ) {
					if ( ! res.ok ) { failed( out, res ); return; }
					step4();
				} ).catch( function () { say( out, t.network ); } );
			}, true );
			go.disabled = nothing;
			go.setAttribute( 'data-perfdealer-start', '1' );
			var out = el( 'div' );
			kids.push( el( 'p', '', {}, [ go, document.createTextNode( ' ' ), button( t.another, step1 ) ] ), out );
			if ( nothing ) { kids.splice( kids.length - 1, 0, el( 'p', t.nothing, { 'class': 'description' } ) ); }
			steps.replaceChildren.apply( steps, lists( r ).length ? kids.slice( 0, 1 ).concat( lists( r ), kids.slice( 1 ) ) : kids );
			upload.hidden = true;
		}

		// Step 4: the import.
		function step4() {
			var out = el( 'div', '', { role: 'status' } );
			steps.replaceChildren( out );
			function show( p ) {
				progress( out, fmt( t.importing, [ p.done, p.total ] ), p.done, p.total );
				if ( ! out.querySelector( 'button' ) ) { out.appendChild( button( t.cancel, cancel ) ); }
			}
			show( { done: 0, total: 0 } );
			watch( 'import', show, function ( st ) { finished( st.import, st.jobs.import ); } );
		}
		function finished( r, job ) {
			upload.hidden = true;
			var again = el( 'p', '', {}, [ button( t.another, step1 ) ] );
			if ( job.cancelled ) {
				steps.replaceChildren( el( 'p', fmt( t.cancelled, [ r.rows_done, job.progress.total ] ), { role: 'status' } ), again );
				return;
			}
			var kids = [ el( 'p', fmt( t.finished, [ r.added, r.updated, r.unchanged, r.skipped, r.trashed ] ), { role: 'status' } ) ];
			if ( r.unlocated > 0 ) { kids.push( el( 'p', fmt( t.unlocated, [ r.unlocated ] ) ), newLookupBox() ); }
			steps.replaceChildren.apply( steps, kids.concat( lists( r ), [ again ] ) );
		}

		// Export.
		function exportLink( name ) {
			exportNotice.replaceChildren( el( 'p', '', {}, [ el( 'a', fmt( t.download, [ name ] ), { href: cfg.root + '/export/file?_wpnonce=' + encodeURIComponent( cfg.nonce ) } ) ] ) );
		}
		function exporting() {
			var out = exportNotice;
			function show( p ) {
				progress( out, fmt( t.exporting, [ p.done, p.total ] ), p.done, p.total );
				if ( ! out.querySelector( 'button' ) ) { out.appendChild( button( t.cancel, cancel ) ); }
			}
			show( { done: 0, total: 0 } );
			watch( 'export', show, function ( st ) {
				if ( st.jobs.export.cancelled || ! st.export.ready ) { say( out, t.export_stop ); return; }
				exportLink( st.export.name );
			} );
		}
		exportBtn.addEventListener( 'click', function () {
			send( '/export' ).then( function ( r ) {
				if ( ! r.ok ) { failed( exportNotice, r ); return; }
				exporting();
			} ).catch( function () { say( exportNotice, t.network ); } );
		} );

		// Open where the server says things are (a reload never loses the report).
		var r = data.report;
		if ( data.jobs.import.running ) {
			upload.hidden = true;
			data.mode === 'dry' ? step3() : step4();
		} else if ( r ) {
			upload.hidden = true;
			r.mode === 'dry' ? ( data.jobs.import.cancelled ? step1() : dryReport( r ) ) : finished( r, data.jobs.import );
		}
		if ( data.jobs.export.running ) {
			exporting();
		} else if ( data.export.ready ) {
			exportLink( data.export.name );
		}
		if ( data.busy && ! data.jobs.import.running && ! data.jobs.export.running ) {
			setBusy( true );
			say( notice, t.busy, true );
		}
	}
}() );
