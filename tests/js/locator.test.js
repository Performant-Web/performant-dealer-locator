const { test } = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const { search, formatDistance, wantsGeocode, mapDealers, startDealers, renderDealer } = require( '../../assets/locator.js' );

const dealers = [
	{ id: 1, name: 'Toronto Front', city: 'Toronto', region: 'ON', postcode: 'M5V 2T6', country: 'CA', lat: 43.6414, lng: -79.3894, categories: [ 1 ] },
	{ id: 2, name: 'Toronto Danforth', city: 'Toronto', region: 'ON', postcode: 'M4C 1A1', country: 'CA', lat: 43.6905, lng: -79.3171, categories: [ 2 ] },
	{ id: 3, name: 'Vancouver Gastown', city: 'Vancouver', region: 'BC', postcode: 'V6B 1A1', country: 'CA', lat: 49.2827, lng: -123.1207, categories: [ 1 ] },
];
const base = { dealers, countries: { CA: 'Canada' }, radius: 50, unit: 'km' };
const names = ( r ) => r.items.map( ( i ) => i.dealer.name );

test( 'a postcode prefix is the origin and the nearest come first', () => {
	const r = search( { ...base, query: 'm5v' } );
	assert.deepEqual( names( r ), [ 'Toronto Front', 'Toronto Danforth' ] );
	assert.ok( Math.abs( r.items[ 0 ].distance ) < 0.001 );
} );

test( 'a city search puts the city first at distance 0', () => {
	const r = search( { ...base, query: 'Vancouver' } );
	assert.equal( names( r )[ 0 ], 'Vancouver Gastown' );
	assert.ok( Math.abs( r.items[ 0 ].distance ) < 0.001 );
} );

test( 'nothing within the radius gives the three nearest with the flag', () => {
	const r = search( { ...base, query: '', origin: { lat: 45, lng: -100 }, radius: 10 } );
	assert.equal( r.fallback, true );
	assert.equal( r.items.length, 3 );
} );

test( 'a ticked category narrows before the rules', () => {
	// 'm5' matches Toronto Front's postcode (2 characters) with no category ticked.
	assert.equal( names( search( { ...base, query: 'm5' } ) )[ 0 ], 'Toronto Front' );
	// Category 2 holds only Toronto Danforth (M4C), so the postcode rule has no 2-character match
	// and Toronto Front must not come back.
	const r = search( { ...base, query: 'm5', categories: [ 2 ] } );
	assert.equal( r.found, false );
	assert.deepEqual( names( r ), [] );
} );

test( 'the postcode origin comes from the category dealers only', () => {
	const montreal = { id: 9, name: 'Montreal Shop', city: 'Montreal', region: 'QC', postcode: 'M5V 9Z9', country: 'CA', lat: 45.5, lng: -73.57, categories: [ 2 ] };
	const all = dealers.concat( montreal );
	// Montreal Shop shares the M5V prefix but is in category 2: with category 1 ticked the origin is
	// Toronto Front's own point and Montreal Shop is not listed.
	const narrowed = search( { ...base, dealers: all, query: 'm5v', categories: [ 1 ] } );
	assert.deepEqual( names( narrowed ), [ 'Toronto Front' ] );
	assert.ok( Math.abs( narrowed.items[ 0 ].distance ) < 0.001 );
	// Without the category both shops match, so the origin moves between them and Montreal Shop is listed.
	const open = search( { ...base, dealers: all, query: 'm5v' } );
	assert.ok( names( open ).includes( 'Montreal Shop' ) );
	assert.ok( open.items[ 0 ].distance > 1 );
} );

test( 'a located and an unlocated city match: located first with distance', () => {
	const extra = { id: 4, name: 'Aaa Toronto Office', city: 'Toronto', categories: [ 1 ] };
	const r = search( { ...base, dealers: dealers.concat( extra ), query: 'toronto' } );
	assert.equal( names( r ).pop(), 'Aaa Toronto Office' );
	assert.notEqual( r.items[ 0 ].distance, null );
	assert.equal( r.items.pop().distance, null );
} );

test( 'more than two words does not use the postcode rule', () => {
	const r = search( { ...base, query: '100 King St W Toronto' } );
	assert.equal( r.found, false );
} );

test( 'a postcode in lower case with a hyphen matches', () => {
	assert.equal( names( search( { ...base, query: 'm5v-2t6' } ) )[ 0 ], 'Toronto Front' );
} );

test( 'a one-character query uses neither the city nor the name rule', () => {
	assert.equal( search( { ...base, query: 't' } ).found, false );
} );

test( 'a dealer at 0, 0 is located and listed', () => {
	const zero = { id: 5, name: 'Null Island', city: 'Nulltown', lat: 0, lng: 0 };
	const r = search( { ...base, dealers: [ zero ], query: 'nulltown' } );
	assert.deepEqual( names( r ), [ 'Null Island' ] );
	assert.equal( r.items[ 0 ].distance, 0 );
} );

test( 'diacritics are ignored', () => {
	const r = search( { ...base, dealers: [ { id: 6, name: 'Shop', city: 'Montréal' } ], query: 'montreal' } );
	assert.equal( r.found, true );
} );

test( 'distance is shown with one decimal under 10 and whole from 10', () => {
	assert.equal( formatDistance( 3.24, 'km', 'en' ), '3.2 km' );
	assert.equal( formatDistance( 48.4, 'mi', 'en' ), '48 mi' );
	assert.equal( formatDistance( 0, 'km', 'en' ), '0 km' );
} );

test( 'rule 6 is tried only when on, nothing matched and the query is 3 to 100 characters', () => {
	assert.equal( wantsGeocode( true, '100 King St W Toronto', false ), true );
	assert.equal( wantsGeocode( false, '100 King St W Toronto', false ), false );
	assert.equal( wantsGeocode( true, 'Toronto', true ), false );
	assert.equal( wantsGeocode( true, ' ab  ', false ), false );
	assert.equal( wantsGeocode( true, 'a  b', false ), true );
	assert.equal( wantsGeocode( true, 'x'.repeat( 100 ), false ), true );
	assert.equal( wantsGeocode( true, 'x'.repeat( 101 ), false ), false );
	assert.equal( wantsGeocode( true, '', false ), false );
} );

test( 'a found point sorts the results from it', () => {
	const query = '100 King St W Toronto';
	assert.equal( search( { ...base, query } ).found, false );
	const r = search( { ...base, query, origin: { lat: 43.648, lng: -79.385 } } );
	assert.deepEqual( names( r ), [ 'Toronto Front', 'Toronto Danforth' ] );
	assert.ok( r.items[ 0 ].distance < r.items[ 1 ].distance );
	assert.equal( r.fallback, false );
} );

test( 'found: false leaves the no-dealer state', () => {
	const r = search( { ...base, query: '100 King St W Toronto', origin: null } );
	assert.equal( r.found, false );
} );

const ctx = { directions: 'https://x.test/?to={lat},{lng}', countries: { CA: 'Canada' } };

test( 'the map hand-off holds only located dealers, numbered by list position', () => {
	const items = [
		{ dealer: dealers[ 0 ], distance: 1 },
		{ dealer: { id: 9, name: 'No point', city: 'X' }, distance: null },
		{ dealer: dealers[ 2 ], distance: 5 },
	];
	const out = mapDealers( items, ctx );
	assert.deepEqual( out.map( ( d ) => [ d.id, d.number ] ), [ [ 1, 1 ], [ 3, 3 ] ] );
	assert.equal( out[ 0 ].directions, 'https://x.test/?to=43.6414,-79.3894' );
	assert.deepEqual( out[ 0 ].lines, [ 'Toronto ON M5V 2T6', 'Canada' ] );
} );

test( 'before a search the map gets the first 500 located dealers by name, unnumbered', () => {
	const many = [];
	for ( let i = 0; i < 600; i++ ) {
		many.push( { id: i, name: 'Dealer ' + String( i ).padStart( 3, '0' ), lat: 1, lng: 2 } );
	}
	many.push( { id: 999, name: 'Aaa unlocated' } );
	const out = startDealers( many, ctx, 'en' );
	assert.equal( out.length, 500 );
	assert.equal( out[ 0 ].name, 'Dealer 000' );
	assert.ok( out.every( ( d ) => d.number === null ) );
} );

const tagged = [
	{ id: 11, name: 'A Red', city: 'Toronto', postcode: 'M5V 1A1', lat: 43.64, lng: -79.39, categories: [ 1 ] },
	{ id: 12, name: 'B Blue', city: 'Toronto', postcode: 'M4C 1A1', lat: 43.69, lng: -79.32, categories: [ 2 ] },
	{ id: 13, name: 'C Both', city: 'Toronto', postcode: 'M5V 2T6', lat: 43.65, lng: -79.38, categories: [ 1, 2 ] },
];
const tbase = { ...base, dealers: tagged, query: '' };

test( 'F12: all keeps dealers in every ticked category, any in at least one', () => {
	assert.deepEqual( names( search( { ...tbase, ticked: [ 1, 2 ], match: 'all' } ) ), [ 'C Both' ] );
	assert.deepEqual( names( search( { ...tbase, ticked: [ 1, 2 ], match: 'any' } ) ), [ 'A Red', 'B Blue', 'C Both' ] );
	assert.deepEqual( names( search( { ...tbase, ticked: [ 1 ], match: 'all' } ) ), [ 'A Red', 'C Both' ] );
	assert.equal( search( { ...tbase, match: 'all' } ).items.length, 3 );
} );

test( 'F12: the block limit is any, the ticks are all', () => {
	assert.deepEqual( names( search( { ...tbase, limit: [ 1 ], ticked: [ 2 ], match: 'all' } ) ), [ 'C Both' ] );
} );

test( 'F12: all with two ticked and no dealer in both says noneAll', () => {
	const r = search( { ...tbase, dealers: tagged.slice( 0, 2 ), ticked: [ 1, 2 ], match: 'all' } );
	assert.equal( r.noneAll, true );
	assert.equal( r.found, false );
	assert.notEqual( search( { ...tbase, dealers: tagged.slice( 0, 2 ), ticked: [ 1 ], match: 'all' } ).noneAll, true );
} );

test( 'F12: a postcode origin comes from the filtered dealers only', () => {
	const r = search( { ...tbase, query: 'm5v', ticked: [ 1, 2 ], match: 'all' } );
	assert.deepEqual( names( r ), [ 'C Both' ] );
	assert.ok( Math.abs( r.items[ 0 ].distance ) < 0.001 );
} );

test( 'readQuery takes perfdealer_q from the fragment, then the query string', () => {
	const { readQuery } = require( '../../assets/locator.js' );
	assert.equal( readQuery( '#perfdealer_q=m5v', '' ), 'm5v' );
	assert.equal( readQuery( '', '?perfdealer_q=m5v' ), 'm5v' );
	assert.equal( readQuery( '#perfdealer_q=m5v', '?perfdealer_q=other' ), 'm5v' );
	assert.equal( readQuery( '#perfdealer_q=Main%20St', '' ), 'Main St' );
	assert.equal( readQuery( '', '' ), '' );
	assert.equal( readQuery( '#perfdealer_q=%20%20', '?perfdealer_q=+' ), '' );
	assert.equal( readQuery( '#other=1', '?page_id=12' ), '' );
} );

// A minimal stand-in for the DOM: enough for renderDealer's fallback (F16, a page cache that strips <template>).
class FakeNode {
	constructor( tag ) {
		this.tagName = tag.toUpperCase();
		this.children = [];
		this.attrs = {};
		this.text = '';
		this.hidden = false;
	}
	setAttribute( key, value ) {
		this.attrs[ key ] = String( value );
	}
	getAttribute( key ) {
		return key in this.attrs ? this.attrs[ key ] : null;
	}
	removeAttribute( key ) {
		delete this.attrs[ key ];
	}
	appendChild( child ) {
		this.children.push( child );
		return child;
	}
	replaceChildren( ...nodes ) {
		this.children = nodes;
	}
	querySelectorAll() {
		return [];
	}
	get textContent() {
		return this.text + this.children.map( ( c ) => c.textContent ).join( '' );
	}
	set textContent( value ) {
		this.text = String( value );
		this.children = [];
	}
}

test( 'with no result template a search still lists each name and Directions', () => {
	const globals = { document: global.document, window: global.window };
	global.document = { createElement: ( tag ) => new FakeNode( tag ), documentElement: { lang: 'en' } };
	global.window = {};
	try {
		const config = { unit: 'km', labels: { directions: 'Directions' }, directions: 'https://maps.example/?q={lat},{lng}', pageUrl: '' };
		const item = { dealer: dealers[ 0 ], distance: 1.5 };
		const li = renderDealer( item, config, { countries: { CA: 'Canada' } }, null );
		assert.equal( li.tagName, 'LI' );
		assert.ok( li.textContent.includes( 'Toronto Front' ) );
		assert.ok( li.textContent.includes( 'Directions' ) );
		assert.ok( li.textContent.includes( 'Toronto ON M5V 2T6' ) );
	} finally {
		global.document = globals.document;
		global.window = globals.window;
	}
} );
