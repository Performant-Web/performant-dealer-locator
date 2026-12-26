const { test } = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const { state, table } = require( '../../assets/hours.js' );

const nine = [ [ '09:00', '17:00' ] ];
const week = { mon: nine, tue: nine, wed: nine, thu: nine, fri: nine };
const dealer = ( extra = {} ) => ( { tz: 'America/Toronto', hours_week: week, ...extra } );
// Wednesday 2026-12-23 in Toronto (UTC-5 in winter).
const wed = ( hhmm ) => Date.parse( `2026-12-23T${ hhmm }:00-05:00` );

test( 'inside an interval: open until its end', () => {
	assert.deepEqual( state( dealer(), wed( '12:00' ) ), { kind: 'open', at: '17:00' } );
} );

test( 'after closing: opens tomorrow (row 4, not row 3)', () => {
	assert.deepEqual( state( dealer(), wed( '18:00' ) ), { kind: 'opens_day', at: '09:00', day: 4 } );
} );

test( 'before opening: opens today', () => {
	assert.deepEqual( state( dealer(), wed( '08:00' ) ), { kind: 'opens_today', at: '09:00' } );
} );

test( 'a special date "closed" replaces the weekly day', () => {
	const d = dealer( { hours_special: [ { date: '2026-12-23', closed: true } ] } );
	assert.deepEqual( state( d, wed( '12:00' ) ), { kind: 'opens_day', at: '09:00', day: 4 } );
} );

test( 'a special date in the past is ignored', () => {
	const d = dealer( { hours_special: [ { date: '2026-12-16', closed: true } ] } );
	assert.equal( state( d, wed( '12:00' ) ).kind, 'open' );
} );

test( 'Friday 22:00-02:00 counts at 01:00 Saturday', () => {
	const d = dealer( { hours_week: { fri: [ [ '22:00', '02:00' ] ] } } );
	assert.deepEqual( state( d, Date.parse( '2026-12-26T01:00:00-05:00' ) ), { kind: 'open', at: '02:00' } );
} );

test( 'temporarily closed wins inside an interval', () => {
	assert.deepEqual( state( dealer( { closed: true } ), wed( '12:00' ) ), { kind: 'closed_temp' } );
} );

test( 'nothing in the next 7 days: closed', () => {
	const d = dealer( { hours_week: { mon: [], tue: [] } } );
	assert.deepEqual( state( d, wed( '12:00' ) ), { kind: 'closed' } );
} );

test( 'an unknown zone or no weekly hours: no badge', () => {
	assert.equal( state( dealer( { tz: 'Mars/Olympus' } ), wed( '12:00' ) ), null );
	assert.equal( state( { tz: 'America/Toronto', hours: 'Mon-Fri' }, wed( '12:00' ) ), null );
} );

test( 'after the 2026-03-08 spring-forward, 09:30 local is open', () => {
	const d = dealer( { hours_week: { sun: nine } } );
	// 09:30 EDT is 13:30 UTC; with the winter offset it would read 08:30 and be closed.
	assert.deepEqual( state( d, Date.parse( '2026-03-08T13:30:00Z' ) ), { kind: 'open', at: '17:00' } );
} );

test( 'open all day with the next day opening at 00:00: no "until"', () => {
	const all = [ [ '00:00', '24:00' ] ];
	assert.deepEqual( state( dealer( { hours_week: { wed: all, thu: all } } ), wed( '12:00' ) ), { kind: 'open' } );
	assert.deepEqual( state( dealer( { hours_week: { wed: all } } ), wed( '12:00' ) ), { kind: 'open', at: '00:00' } );
} );

test( 'the table: week from Monday, today marked, special dates in the next 30 days only', () => {
	const d = dealer( {
		hours_special: [
			{ date: '2026-12-16', closed: true },
			{ date: '2026-12-24', intervals: [ [ '09:00', '12:00' ] ] },
			{ date: '2027-02-01', closed: true },
		],
	} );
	const t = table( d, wed( '12:00' ) );
	assert.deepEqual( t.week.map( ( r ) => r.day ), [ 1, 2, 3, 4, 5, 6, 0 ] );
	assert.deepEqual( t.week.filter( ( r ) => r.today ).map( ( r ) => r.day ), [ 3 ] );
	assert.deepEqual( t.special.map( ( e ) => e.date ), [ '2026-12-24' ] );
} );

test( 'weekly hours but an empty time zone: no badge, not the device zone', () => {
	assert.equal( state( dealer( { tz: '' } ), wed( '12:00' ) ), null );
} );
