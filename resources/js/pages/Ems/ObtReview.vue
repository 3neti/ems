<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import PdfPreview from './PdfPreview.vue';

const props = defineProps({ sources: Array, bundle: Object, failure: String, namedAccess: Boolean, operatorName: String, canApprove: { type: Boolean, default: true } });
const generate = useForm({ source: '', cluster: '', label: '' });
const approve = useForm({ fingerprint: props.bundle?.fingerprint ?? '', reviewer: '', reference: '', confirmed: false });
const compile = useForm({});
const page = ref(1);
watch(() => props.bundle?.id, () => { page.value = 1; });
watch(() => props.bundle?.fingerprint, value => { approve.fingerprint = value ?? ''; });
</script>

<template>
    <main class="review">
        <header><Link :href="namedAccess ? '/ems/workspace' : '/ems/compile'">{{ namedAccess ? 'Election workspace' : 'Precinct compiler' }}</Link><h1>Ballot template review</h1></header>
        <p v-if="failure" role="alert">{{ failure }}</p>
        <form v-if="!namedAccess" @submit.prevent="generate.post('/ems/obt')" class="generation">
            <label>Reviewed electoral source<select v-model="generate.source" required><option disabled value="">Select source</option><option v-for="source in sources" :key="source">{{ source }}</option></select></label>
            <label>Cluster ID<input v-model="generate.cluster" required maxlength="100" /></label>
            <label>Ballot title<input v-model="generate.label" required maxlength="200" /></label>
            <button :disabled="generate.processing || !sources.length">{{ generate.processing ? 'Generating...' : 'Generate preview' }}</button>
        </form>
        <p v-if="!namedAccess && !sources.length">No reviewed electoral sources mounted.</p>
        <p v-for="error in generate.errors" :key="error" role="alert">{{ error }}</p>
        <section v-if="bundle">
            <h2>{{ bundle.style.label }}</h2>
            <p class="notice">{{ bundle.manifest.demonstration ? 'DEMONSTRATION ONLY' : 'Local operator review' }}. Not COMELEC certification. Packages remain prepared, not commissioned.</p>
            <dl><dt>Cluster</dt><dd>{{ bundle.request.cluster_id }}</dd><dt>Source</dt><dd>{{ bundle.request.source_review.reference }} / {{ bundle.request.source_review.version }}</dd><dt>Source reviewer and record</dt><dd>{{ bundle.request.source_review.reviewer }} / {{ bundle.request.source_review.review_reference }}</dd><dt>PDF SHA-256</dt><dd>{{ bundle.manifest.obt_sha256 }}</dd><dt>Mapping SHA-256</dt><dd>{{ bundle.manifest.mapping_sha256 }}</dd></dl>
            <template v-if="bundle.manifest.profile === 'ems-full-face-historical-demo.v1'">
                <label>Ballot page
                    <select v-model.number="page"><option :value="1">1 / 2</option><option :value="2">2 / 2</option></select>
                </label>
                <a :href="`/ems/obt/${bundle.id}/pdf`" target="_blank" rel="noopener">Open generated PDF</a>
                <img :src="`/ems/workspace/revisions/${bundle.request.authoring.revision_id}/reference-ballot?page=${page}`"
                    :alt="`Full-face ballot page ${page}`" class="mt-3 block w-full" />
            </template>
            <PdfPreview v-else :src="`/ems/obt/${bundle.id}/pdf`" />
            <dl v-if="bundle.manifest.bdt"><dt>Ballot design</dt><dd>{{ bundle.manifest.bdt.id }} / {{ bundle.manifest.bdt.version }}</dd><dt>BDT SHA-256</dt><dd>{{ bundle.manifest.bdt.sha256 }}</dd></dl>
            <p v-else>Legacy OBT: no versioned BDT binding.</p>
            <section v-for="contest in bundle.style.contests" :key="contest.contest_id" class="contest">
                <h3>{{ contest.title }}: up to {{ contest.maximum_selections }}</h3>
                <ul><li v-for="candidate in contest.candidates" :key="candidate.code">{{ candidate.name }} ({{ candidate.code }})</li></ul>
            </section>
            <form v-if="!bundle.approval && canApprove" @submit.prevent="approve.post(`/ems/obt/${bundle.id}/approve`)">
                <p v-if="namedAccess">Reviewer: {{ operatorName }}</p>
                <label v-else>Reviewer name<input v-model="approve.reviewer" required maxlength="200" /></label>
                <label>Review record reference<input v-model="approve.reference" required maxlength="500" /></label>
                <label class="confirmation"><input type="checkbox" v-model="approve.confirmed" required />I reviewed the source evidence, contest coverage, candidate mapping and PDF layout.</label>
                <button :disabled="approve.processing || !approve.confirmed">Record {{ bundle.manifest.demonstration ? 'demonstration' : 'local' }} approval</button>
            </form>
            <div v-else-if="bundle.approval"><p>Approval: {{ bundle.approval.status }} by {{ bundle.approval.reviewer }}</p><button :disabled="compile.processing" @click="compile.post(`/ems/obt/${bundle.id}/compile`)">{{ compile.processing ? 'Compiling...' : 'Compile cluster with approved OBT' }}</button></div>
            <p v-else>Awaiting an authorized reviewer.</p>
            <p v-for="error in { ...approve.errors, ...compile.errors }" :key="error" role="alert">{{ error }}</p>
            <details><summary>Review evidence</summary><pre>{{ JSON.stringify(bundle, null, 2) }}</pre></details>
        </section>
    </main>
</template>

<style scoped>
.review{max-width:1100px;margin:auto;padding:32px 20px;color:#f1f5f9;letter-spacing:0}
header,section,form{margin-bottom:24px}h1{font-size:26px;margin:16px 0}h2{font-size:22px}h3{font-size:17px}a{color:#67e8f9;text-decoration:underline}
.generation{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;border-bottom:1px solid #475569;padding-bottom:24px}
label{display:block;margin:12px 0}input,select{display:block;width:100%;background:#111827;border:1px solid #64748b;color:white;padding:10px;margin-top:6px;min-width:0}
button{background:#a7f3d0;color:#111827;padding:10px 16px;font-weight:600;align-self:end;white-space:normal}button:disabled{opacity:.5}
.notice{color:#fde68a;margin:14px 0}dl{display:grid;grid-template-columns:180px minmax(0,1fr);gap:8px;margin:16px 0}dd{overflow-wrap:anywhere}iframe{display:block;width:100%;height:720px;border:1px solid #64748b;margin:16px 0;background:white}
.contest{border-bottom:1px solid #475569;padding:12px 0}li{margin:6px 0}.confirmation{display:flex;gap:12px;align-items:start}.confirmation input{width:18px;flex-shrink:0}pre{overflow:auto;max-height:480px;font-size:12px}[role=alert]{color:#fda4af;margin:12px 0}
@media(max-width:600px){.generation{grid-template-columns:1fr}dl{grid-template-columns:1fr}iframe{height:500px}}
</style>
