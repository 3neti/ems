import test from 'node:test';
import assert from 'node:assert/strict';
import { canvassingContext } from '../../resources/js/ems/canvassing-context.js';

const summary = {
    mode: 'domestic',
    location: { Province: 'BATANGAS', 'City / municipality': 'SANTA TERESITA' },
};

test('shows the bounded reference for the matching election and locality', () => {
    const context = canvassingContext('2025NLE', summary);
    assert.equal(context.authorities.length, 3);
    assert.equal(context.sources.length, 2);
    assert.match(context.authorities[0].authority, /Santa Teresita/);
});

test('does not extend the reference to another election', () => {
    assert.equal(canvassingContext('2028NLE', summary), null);
});

test('does not infer routes for other localities or voting modes', () => {
    assert.equal(canvassingContext('2025NLE', { ...summary, location: { ...summary.location, 'City / municipality': 'MANILA' } }), null);
    assert.equal(canvassingContext('2025NLE', { ...summary, mode: 'OV' }), null);
});

test('handles missing summaries without inventing routing data', () => {
    assert.equal(canvassingContext('2025NLE', null), null);
});
