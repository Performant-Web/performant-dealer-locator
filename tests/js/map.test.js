const { test } = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const { markerStyle } = require( '../../assets/map.js' );

const cats = {
	3: { id: 3, color: '#2271b1', text: '#ffffff' },
	5: { id: 5, icon: 'http://example.test/a.png' },
	7: { id: 7, color: '#d63638', text: '#ffffff' },
	9: { id: 9 },
};

test( 'an icon on a higher id beats a colour on a lower one', () => {
	assert.deepEqual( markerStyle( [ 7, 5, 3 ], cats ), { icon: 'http://example.test/a.png' } );
} );

test( 'the lowest id with a colour when there is no icon', () => {
	assert.deepEqual( markerStyle( [ 7, 3 ], cats ), { color: '#2271b1', text: '#ffffff' } );
} );

test( 'null when no category is styled or known', () => {
	assert.equal( markerStyle( [ 9, 99 ], cats ), null );
	assert.equal( markerStyle( [], cats ), null );
} );

test( 'a malformed colour is ignored', () => {
	const bad = { 1: { id: 1, color: 'red;x', text: '#000000' }, 2: { id: 2, color: '#000000', text: '#ffffff' } };
	assert.deepEqual( markerStyle( [ 1, 2 ], bad ), { color: '#000000', text: '#ffffff' } );
} );

test( 'a broken icon falls back to the colour', () => {
	assert.deepEqual( markerStyle( [ 3, 5 ], cats, true ), { color: '#2271b1', text: '#ffffff' } );
} );
