<script setup>
import { onBeforeUnmount, ref, watch } from 'vue';
import { getDocument, PDFWorker } from 'pdfjs-dist';
import PdfWorker from 'pdfjs-dist/build/pdf.worker.min.mjs?worker';
import { fetchPreviewPdf } from '../../ems/pdf-preview';

const props = defineProps({ src: { type: String, required: true } });
const surface = ref(null);
const pageNumber = ref(1);
const pages = ref(0);
const busy = ref(true);
const failure = ref('');
let documentTask;
let pdf;
let controller;
let renderTask;
let workerPort;
let generation = 0;
let rendering = 0;

async function renderPage() {
    const current = ++rendering;
    renderTask?.cancel();
    surface.value?.replaceChildren();
    if (!pdf) return;
    busy.value = true;
    failure.value = '';
    try {
        const page = await pdf.getPage(pageNumber.value);
        if (current !== rendering) return;
        const canvas = document.createElement('canvas');
        const viewport = page.getViewport({ scale: 1.6 });
        canvas.width = Math.ceil(viewport.width);
        canvas.height = Math.ceil(viewport.height);
        canvas.setAttribute('role', 'img');
        canvas.setAttribute('aria-label', `Ballot template PDF page ${pageNumber.value}`);
        renderTask = page.render({ canvasContext: canvas.getContext('2d'), viewport });
        await renderTask.promise;
        if (current === rendering) surface.value?.replaceChildren(canvas);
    } catch (error) {
        if (current === rendering && error.name !== 'RenderingCancelledException') failure.value = error.message;
    } finally {
        if (current === rendering) busy.value = false;
    }
}

async function load() {
    const current = ++generation;
    ++rendering;
    controller?.abort();
    renderTask?.cancel();
    const previous = documentTask;
    const previousPort = workerPort;
    documentTask = null;
    workerPort = null;
    pdf = null;
    pages.value = 0;
    pageNumber.value = 1;
    failure.value = '';
    busy.value = true;
    surface.value?.replaceChildren();
    controller = new AbortController();
    try {
        await previous?.destroy();
        previousPort?.terminate();
        if (current !== generation) return;
        const data = await fetchPreviewPdf(props.src, controller.signal);
        if (current !== generation) return;
        workerPort = new PdfWorker();
        documentTask = getDocument({ data, worker: new PDFWorker({ port: workerPort }), isEvalSupported: false });
        const loaded = await documentTask.promise;
        if (current !== generation) return;
        pdf = loaded;
        pages.value = loaded.numPages;
        await renderPage();
    } catch (error) {
        if (current === generation && error.name !== 'AbortError') {
            failure.value = error.message;
            busy.value = false;
        }
    }
}

watch(() => props.src, load, { immediate: true });
watch(pageNumber, () => { if (pdf) renderPage(); });
onBeforeUnmount(() => {
    ++generation;
    ++rendering;
    controller?.abort();
    renderTask?.cancel();
    documentTask?.destroy();
    workerPort?.terminate();
});
</script>

<template>
    <div class="pdf-preview" :aria-busy="busy">
        <div class="toolbar">
            <label v-if="pages">Page <select v-model.number="pageNumber" :disabled="busy"><option v-for="page in pages" :key="page" :value="page">{{ page }} / {{ pages }}</option></select></label>
            <a :href="src" target="_blank" rel="noopener">Open original PDF</a>
        </div>
        <p v-if="busy" role="status">Loading ballot preview...</p>
        <div v-if="failure" role="alert"><p>{{ failure }}</p><button type="button" @click="load">Retry preview</button></div>
        <div ref="surface" class="page-surface"></div>
    </div>
</template>

<style scoped>
.pdf-preview{margin:16px 0;border-block:1px solid #64748b;padding-block:12px;min-height:240px}
.toolbar{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:12px}
label{display:flex;align-items:center;gap:8px}select,button{background:#f8fafc;color:#111827;padding:8px;border:1px solid #64748b}a{color:#67e8f9;text-decoration:underline}
.page-surface{width:100%;overflow:auto}.page-surface :deep(canvas){display:block;width:100%;height:auto;background:white}
[role=alert]{color:#fda4af;overflow-wrap:anywhere}[role=status]{padding:24px 0}
</style>
