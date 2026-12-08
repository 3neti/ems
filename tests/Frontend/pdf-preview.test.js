import { test } from 'node:test';
import assert from 'node:assert/strict';
import { fetchPreviewPdf } from '../../resources/js/ems/pdf-preview.js';

test('loads original PDF bytes with authenticated no-cache request', async () => {
    const signal = new AbortController().signal;
    const bytes = await fetchPreviewPdf('/test.pdf', signal, async (url, options) => {
        assert.equal(url, '/test.pdf');
        assert.equal(options.signal, signal);
        assert.equal(options.credentials, 'same-origin');
        assert.equal(options.cache, 'no-store');
        return new Response('%PDF-1.7\nfixture', { headers: { 'Content-Type': 'application/pdf' } });
    });
    assert.equal(new TextDecoder().decode(bytes), '%PDF-1.7\nfixture');
});

test('exposes gateway errors instead of blank preview', async () => {
    await assert.rejects(fetchPreviewPdf('/test', undefined, async () => new Response('', { status: 504 })), /504/);
});

test('rejects login HTML returned by an expired session', async () => {
    await assert.rejects(fetchPreviewPdf('/test', undefined, async () => new Response('<html>Login</html>', { headers: { 'Content-Type': 'text/html' } })), /session may have expired/);
});

test('rejects invalid document bytes even with a PDF content type', async () => {
    await assert.rejects(fetchPreviewPdf('/test', undefined, async () => new Response('invalid', { headers: { 'Content-Type': 'application/pdf' } })), /not a valid PDF/);
});

test('propagates aborted requests', async () => {
    await assert.rejects(fetchPreviewPdf('/test', undefined, async () => { throw new DOMException('Cancelled', 'AbortError'); }), { name: 'AbortError' });
});
