export async function fetchPreviewPdf(url, signal, fetcher = fetch) {
    const response = await fetcher(url, {
        signal,
        credentials: 'same-origin',
        cache: 'no-store',
        headers: { Accept: 'application/pdf' },
    });
    if (!response.ok) throw new Error(`PDF request failed (${response.status}). Please retry.`);
    if (!response.headers.get('content-type')?.toLowerCase().startsWith('application/pdf')) {
        throw new Error('The server did not return a PDF. Your session may have expired; refresh and sign in again.');
    }
    const bytes = new Uint8Array(await response.arrayBuffer());
    if (new TextDecoder().decode(bytes.slice(0, 5)) !== '%PDF-') {
        throw new Error('The returned document is not a valid PDF.');
    }
    return bytes;
}
