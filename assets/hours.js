/**
 * Opening hours in the browser (SPEC F10): the Open now badge and the hours table.
 * Works only from the public data and the device clock; it makes no request.
 */
( function () {
	const KEYS = [ 'sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat' ];
	const NAMES = [ 'Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat' ];

	// The dealer's local date, weekday (0 = Sunday) and minute of the day; null for a zone the browser lacks.
	function local( tz, nowMs ) {
		try {
			const parts = {};
			new Intl.DateTimeFormat( 'en-US', {
				timeZone: tz || undefined,
				weekday: 'short',
				hour: '2-digit',
				minute: '2-digit',
				year: 'numeric',
				month: '2-digit',
				day: '2-digit',
				hourCycle: 'h23',
			} )
				.formatToParts( nowMs )
				.forEach( ( p ) => ( parts[ p.type ] = p.value ) );
			return {
				date: parts.year + '-' + parts.month + '-' + parts.day,
				day: NAMES.indexOf( parts.weekday ),
				min:
						( Number( parts.hour ) % 24 ) * 60 + Number( parts.minute ),
			};
		} catch {
			return null;
		}
	}

	function addDays( date, k ) {
		const [ y, m, d ] = date.split( '-' ).map( Number );
		return new Date( Date.UTC( y, m - 1, d + k ) )
			.toISOString()
			.slice( 0, 10 );
	}

	function minutes( text ) {
		const [ h, m ] = text.split( ':' ).map( Number );
		return h * 60 + m;
	}

	// One date's intervals as minutes; a special date replaces the weekly day; overnight ends pass 1440.
	function dayList( dealer, date, day ) {
		const special = ( dealer.hours_special || [] ).find(
			( e ) => e.date === date
		);
		let list = ( dealer.hours_week || {} )[ KEYS[ day ] ] || [];
		if ( special ) {
			list = special.closed ? [] : special.intervals || [];
		}
		return list
			.map( ( pair ) => {
				const from = minutes( pair[ 0 ] );
				const to = minutes( pair[ 1 ] );
				return [ from, to <= from ? to + 1440 : to ];
			} )
			.sort( ( a, b ) => a[ 0 ] - b[ 0 ] );
	}

	function hhmm( min ) {
		const m = ( ( min % 1440 ) + 1440 ) % 1440;
		return (
			String( Math.floor( m / 60 ) ).padStart( 2, '0' ) +
			':' +
			String( m % 60 ).padStart( 2, '0' )
		);
	}

	function state( dealer, nowMs ) {
		// No time zone stored: no badge, rather than the visitor's own zone (SPEC F10).
		const now =
			dealer && dealer.hours_week && dealer.tz
				? local( dealer.tz, nowMs )
				: null;
		if ( ! now ) {
			return null;
		}
		if ( dealer.closed ) {
			return { kind: 'closed_temp' };
		}
		const today = dayList( dealer, now.date, now.day );
		const spill = dayList(
			dealer,
			addDays( now.date, -1 ),
			( now.day + 6 ) % 7
		)
			.filter( ( i ) => i[ 1 ] > 1440 )
			.map( ( i ) => [ 0, i[ 1 ] - 1440 ] );
		const open = spill
			.concat( today )
			.find( ( i ) => i[ 0 ] <= now.min && now.min < i[ 1 ] );
		if ( open ) {
			const next = dayList(
				dealer,
				addDays( now.date, 1 ),
				( now.day + 1 ) % 7
			);
			const allDay =
				open[ 1 ] === 1440 && next.length && next[ 0 ][ 0 ] === 0;
			return allDay
				? { kind: 'open' }
				: { kind: 'open', at: hhmm( open[ 1 ] ) };
		}
		const later = today.find( ( i ) => i[ 0 ] > now.min );
		if ( later ) {
			return { kind: 'opens_today', at: hhmm( later[ 0 ] ) };
		}
		for ( let k = 1; k <= 7; k++ ) {
			const day = ( now.day + k ) % 7;
			const list = dayList( dealer, addDays( now.date, k ), day );
			if ( list.length ) {
				return { kind: 'opens_day', at: hhmm( list[ 0 ][ 0 ] ), day };
			}
		}
		return { kind: 'closed' };
	}

	// The week from Monday and the special dates in the next 30 days; today marked in the dealer's zone.
	function table( dealer, nowMs ) {
		const now = local( dealer.tz, nowMs );
		const week = [ 1, 2, 3, 4, 5, 6, 0 ].map( ( day ) => ( {
			day,
			intervals: ( dealer.hours_week || {} )[ KEYS[ day ] ] || [],
			today: !! now && now.day === day,
		} ) );
		const end = now ? addDays( now.date, 30 ) : '';
		const special = ( dealer.hours_special || [] ).filter(
			( e ) => now && e.date >= now.date && e.date <= end
		);
		return { week, special };
	}

	function el( tag, text, cls ) {
		const node = document.createElement( tag );
		node.textContent = text || '';
		if ( cls ) {
			node.className = cls;
		}
		return node;
	}

	function fmt( lang, options, ms ) {
		return new Intl.DateTimeFormat( lang || undefined, {
			timeZone: 'UTC',
			...options,
		} ).format( ms );
	}

	function time( lang, at ) {
		if ( at === '24:00' ) {
			return at;
		}
		const [ h, m ] = at.split( ':' ).map( Number );
		return fmt(
			lang,
			{ hour: '2-digit', minute: '2-digit', hourCycle: 'h23' },
			Date.UTC( 2000, 0, 1, h, m )
		);
	}

	function dayName( lang, day ) {
		return fmt( lang, { weekday: 'short' }, Date.UTC( 2023, 0, 1 + day ) );
	}

	function intervalsText( list, labels, lang ) {
		if ( ! list.length ) {
			return labels.closed;
		}
		if (
			list.length === 1 &&
			list[ 0 ][ 0 ] === '00:00' &&
			list[ 0 ][ 1 ] === '24:00'
		) {
			return labels.open_24;
		}
		return list
			.map( ( i ) => time( lang, i[ 0 ] ) + '–' + time( lang, i[ 1 ] ) )
			.join( ', ' );
	}

	function badgeText( s, labels, lang ) {
		const at = s.at && time( lang, s.at );
		const text = {
			closed_temp: labels.temp_closed,
			open:
					labels.open_now +
					( at ? ' ' + labels.until.replace( '%s', at ) : '' ),
			opens_today:
					labels.closed_now + ', ' + labels.opens_at.replace( '%s', at ),
			opens_day:
				labels.closed_now +
				', ' +
				labels.opens_day
						.replace(
							'%1$s',
							s.day === undefined ? '' : dayName( lang, s.day )
						)
						.replace( '%2$s', at ),
			closed: labels.closed,
		};
		return text[ s.kind ];
	}

	function badge( dealer, nowMs, labels, lang ) {
		const s = state( dealer, nowMs );
		return s
			? el(
					'span',
					badgeText( s, labels, lang ),
					'perfdealer-hours-state'
			  )
			: null;
	}

	function details( dealer, nowMs, labels, lang ) {
		if ( ! dealer.hours_week ) {
			return null;
		}
		const t = table( dealer, nowMs );
		const box = el( 'details', '', 'perfdealer-hours' );
		const body = el( 'tbody' );
		box.appendChild( el( 'summary', labels.hours_title ) );
		t.week.forEach( ( row ) => {
			const tr = el( 'tr', '', row.today ? 'perfdealer-today' : '' );
			const th = el(
				'th',
				( row.today ? labels.today + ' ' : '' ) +
					dayName( lang, row.day )
			);
			th.setAttribute( 'scope', 'row' );
			tr.append(
				th,
				el( 'td', intervalsText( row.intervals, labels, lang ) )
			);
			body.appendChild( tr );
		} );
		t.special.forEach( ( e ) => {
			const [ y, m, d ] = e.date.split( '-' ).map( Number );
			const tr = el( 'tr' );
			const th = el(
				'th',
				fmt(
					lang,
					{ weekday: 'short', day: 'numeric', month: 'short' },
					Date.UTC( y, m - 1, d )
				)
			);
			th.setAttribute( 'scope', 'row' );
			tr.append(
				th,
				el(
					'td',
					intervalsText(
						e.closed ? [] : e.intervals || [],
						labels,
						lang
					)
				)
			);
			body.appendChild( tr );
		} );
		box.appendChild( el( 'table' ) ).appendChild( body );
		return box;
	}

	const api = { state, table, badge, details };
	if ( typeof module !== 'undefined' ) {
		module.exports = api;
	} else if ( typeof window !== 'undefined' ) {
		window.perfdealerHours = api;
	}
} )();
