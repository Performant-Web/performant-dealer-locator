const { test } = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const { group } = require( '../../assets/cluster.js' );

const p = ( id, x, y ) => ( { id, x, y } );

test( 'points in one cell form one cluster at their mean', () => {
	const r = group( [ p( 1, 10, 10 ), p( 2, 30, 50 ), p( 3, 20, 30 ) ], 60 );
	assert.equal( r.clusters.length, 1 );
	assert.deepEqual( r.clusters[ 0 ].ids, [ 1, 2, 3 ] );
	assert.equal( r.clusters[ 0 ].x, 20 );
	assert.equal( r.clusters[ 0 ].y, 30 );
	assert.deepEqual( r.singles, [] );
} );

test( 'points two cells apart stay single', () => {
	const r = group( [ p( 1, 10, 10 ), p( 2, 130, 10 ) ], 60 );
	assert.equal( r.clusters.length, 0 );
	assert.deepEqual( r.singles, [ 1, 2 ] );
} );

test( 'no points and one point', () => {
	assert.deepEqual( group( [], 60 ), { clusters: [], singles: [] } );
	assert.deepEqual( group( [ p( 7, 5, 5 ) ], 60 ), { clusters: [], singles: [ 7 ] } );
} );

test( 'two points at the same pixel are one cluster of 2', () => {
	const r = group( [ p( 1, 100, 100 ), p( 2, 100, 100 ) ], 60 );
	assert.equal( r.clusters.length, 1 );
	assert.equal( r.clusters[ 0 ].ids.length, 2 );
} );

test( 'the result does not depend on input order', () => {
	const pts = [ p( 1, 10, 10 ), p( 2, 20, 15 ), p( 3, 200, 10 ), p( 4, 205, 12 ), p( 5, 400, 400 ), p( 6, 0.1, 0.3 ) ];
	const a = group( pts, 60 );
	assert.deepEqual( group( pts.slice().reverse(), 60 ), a );
	assert.deepEqual( group( [ pts[ 3 ], pts[ 0 ], pts[ 5 ], pts[ 1 ], pts[ 4 ], pts[ 2 ] ], 60 ), a );
} );

test( 'negative coordinates use floor cells', () => {
	const r = group( [ p( 1, -10, 5 ), p( 2, -50, 5 ), p( 3, 10, 5 ) ], 60 );
	assert.deepEqual( r.clusters.map( ( c ) => c.ids ), [ [ 1, 2 ] ] );
	assert.deepEqual( r.singles, [ 3 ] );
} );
