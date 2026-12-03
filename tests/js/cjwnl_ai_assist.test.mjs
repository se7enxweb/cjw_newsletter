// The decisions of the AI assist script of the send form, without a page and without dependencies:
//
//   node --test extension/cjw_newsletter/tests/js/cjwnl_ai_assist.test.mjs
//
// @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
// @license GNU General Public License v2.0 (or any later version)

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';

const require = createRequire( import.meta.url );
const CjwnlAiAssist = require( '../../design/standard/javascript/cjwnl_ai_assist.js' );

test( 'Use fills an empty variant: the first empty one, a typed one is kept', () => {
    assert.equal( CjwnlAiAssist.firstEmptyIndex( [ 'Typed', '' ] ), 1 );
    assert.equal( CjwnlAiAssist.firstEmptyIndex( [ 'Typed', '  ', '' ] ), 1 );
    assert.equal( CjwnlAiAssist.firstEmptyIndex( [ '', 'Typed' ] ), 0 );
    assert.equal( CjwnlAiAssist.useDisabled( [ 'Typed', '' ] ), false );
} );

test( 'No empty variant: Use is unavailable', () => {
    assert.equal( CjwnlAiAssist.firstEmptyIndex( [ 'A', 'B' ] ), -1 );
    assert.equal( CjwnlAiAssist.useDisabled( [ 'A', 'B' ] ), true );
    assert.equal( CjwnlAiAssist.useDisabled( [] ), true );
} );

test( 'Proposals are listed with the mark, nothing is filled without a click', () => {
    const items = CjwnlAiAssist.proposalItems( { ok: true, items: [ 'X', '', 3, null ] } );
    assert.deepEqual( items, [ { text: 'X', label: 'AI — check' } ] );
    assert.deepEqual( CjwnlAiAssist.proposalItems( { ok: true, items: [ 'X' ] }, 'KI — prüfen' ), [ { text: 'X', label: 'KI — prüfen' } ] );
    assert.deepEqual( CjwnlAiAssist.proposalItems( { ok: false } ), [] );
    assert.deepEqual( CjwnlAiAssist.proposalItems( null ), [] );
    // the list functions only read: an input array passed in stays as it is
    const values = [ 'Typed', '' ];
    CjwnlAiAssist.proposalItems( { ok: true, items: [ 'Spring news' ] } );
    assert.deepEqual( values, [ 'Typed', '' ] );
} );

test( 'Review findings keep known kinds and map the rest to unclear', () => {
    const items = CjwnlAiAssist.findingItems( { ok: true, items: [
        { kind: 'spelling', passage: 'recieve', suggestion: 'receive' },
        { kind: 'style', passage: 'p', suggestion: 's' },
        { passage: 'p2' },
        'not an object'
    ] } );
    assert.deepEqual( items, [
        { kind: 'spelling', passage: 'recieve', suggestion: 'receive' },
        { kind: 'unclear', passage: 'p', suggestion: 's' },
        { kind: 'unclear', passage: 'p2', suggestion: '' }
    ] );
    assert.deepEqual( CjwnlAiAssist.findingItems( { ok: false, error: 'x' } ), [] );
} );

test( 'An answer that is not ok shows its error or the fallback', () => {
    assert.equal( CjwnlAiAssist.errorText( { ok: false, error: 'The AI service is not available.' }, 'failed' ), 'The AI service is not available.' );
    assert.equal( CjwnlAiAssist.errorText( { ok: false, error: '' }, 'failed' ), 'failed' );
    assert.equal( CjwnlAiAssist.errorText( undefined, 'failed' ), 'failed' );
} );
