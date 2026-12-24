const { search, formatDistance } = require( '../../assets/locator.js' );

const dealers = [
	{ id: 1, name: 'Toronto Front', city: 'Toronto', region: 'ON', postcode: 'M5V 2T6', country: 'CA', lat: 43.6414, lng: -79.3894, categories: [ 1 ] },
	{ id: 2, name: 'Toronto Danforth', city: 'Toronto', region: 'ON', postcode: 'M4C 1A1', country: 'CA', lat: 43.6905, lng: -79.3171, categories: [ 2 ] },
	{ id: 3, name: 'Vancouver Gastown', city: 'Vancouver', region: 'BC', postcode: 'V6B 1A1', country: 'CA', lat: 49.2827, lng: -123.1207, categories: [ 1 ] },
];
const base = { dealers, countries: { CA: 'Canada' }, radius: 50, unit: 'km' };
const names = ( r ) => r.items.map( ( i ) => i.dealer.name );

test( 'a postcode prefix is the origin and the nearest come first', () => {
	const r = search( { ...base, query: 'm5v' } );
	expect( names( r ) ).toEqual( [ 'Toronto Front', 'Toronto Danforth' ] );
	expect( r.items[ 0 ].distance ).toBeCloseTo( 0, 3 );
} );

test( 'a city search puts the city first at distance 0', () => {
	const r = search( { ...base, query: 'Vancouver' } );
	expect( names( r )[ 0 ] ).toBe( 'Vancouver Gastown' );
	expect( r.items[ 0 ].distance ).toBeCloseTo( 0, 3 );
} );

test( 'nothing within the radius gives the three nearest with the flag', () => {
	const r = search( { ...base, query: '', origin: { lat: 45, lng: -100 }, radius: 10 } );
	expect( r.fallback ).toBe( true );
	expect( r.items ).toHaveLength( 3 );
} );

test( 'a ticked category narrows before the rules', () => {
	const r = search( { ...base, query: 'm', categories: [ 1 ] } );
	expect( names( r ) ).not.toContain( 'Toronto Danforth' );
	const p = search( { ...base, query: 'm4c', categories: [ 1 ] } );
	// M4C is in category 2 only: with category 1 the postcode rule has no 2-character match.
	expect( names( p ) ).not.toContain( 'Toronto Danforth' );
} );

test( 'the postcode origin comes from the category dealers only', () => {
	const r = search( { ...base, query: 'm', categories: [ 1 ], dealers: dealers.concat( { id: 9, name: 'Montreal', city: 'Montreal', postcode: 'H2X 1A1', lat: 45.5, lng: -73.57, categories: [ 2 ] } ) } );
	expect( names( r ) ).not.toContain( 'Montreal' );
} );

test( 'a located and an unlocated city match: located first with distance', () => {
	const extra = { id: 4, name: 'Aaa Toronto Office', city: 'Toronto', categories: [ 1 ] };
	const r = search( { ...base, dealers: dealers.concat( extra ), query: 'toronto' } );
	expect( names( r ).pop() ).toBe( 'Aaa Toronto Office' );
	expect( r.items[ 0 ].distance ).not.toBeNull();
	expect( r.items.pop().distance ).toBeNull();
} );

test( 'more than two words does not use the postcode rule', () => {
	const r = search( { ...base, query: '100 King St W Toronto' } );
	expect( r.found ).toBe( false );
} );

test( 'a postcode in lower case with a hyphen matches', () => {
	expect( names( search( { ...base, query: 'm5v-2t6' } ) )[ 0 ] ).toBe( 'Toronto Front' );
} );

test( 'a one-character query uses neither the city nor the name rule', () => {
	expect( search( { ...base, query: 't' } ).found ).toBe( false );
} );

test( 'a dealer at 0, 0 is located and listed', () => {
	const zero = { id: 5, name: 'Null Island', city: 'Nulltown', lat: 0, lng: 0 };
	const r = search( { ...base, dealers: [ zero ], query: 'nulltown' } );
	expect( names( r ) ).toEqual( [ 'Null Island' ] );
	expect( r.items[ 0 ].distance ).toBe( 0 );
} );

test( 'diacritics are ignored', () => {
	const r = search( { ...base, dealers: [ { id: 6, name: 'Shop', city: 'Montréal' } ], query: 'montreal' } );
	expect( r.found ).toBe( true );
} );

test( 'distance is shown with one decimal under 10 and whole from 10', () => {
	expect( formatDistance( 3.24, 'km', 'en' ) ).toBe( '3.2 km' );
	expect( formatDistance( 48.4, 'mi', 'en' ) ).toBe( '48 mi' );
	expect( formatDistance( 0, 'km', 'en' ) ).toBe( '0 km' );
} );
