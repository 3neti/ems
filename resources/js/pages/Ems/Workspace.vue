<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import PdfPreview from './PdfPreview.vue';
const props = defineProps({ election: String, operator: Object, revisions: Array, selected: Object, source: Object, validations: Array, runs: Array, designs: Array, designColors: Array, referenceBallot: Object, referenceDemo: Object, referenceDesignHash: String, inputSets: Array, selectedInputSet: String });
const administrator = computed(() => props.operator.role === 'administrator');
const reviewer = computed(() => ['administrator', 'reviewer'].includes(props.operator.role));
const create = useForm({ title: '', election_date: '', languages: ['en'], demonstration: true, input_set: null });
watch(() => create.input_set, value => { if (value) create.demonstration = true; });
const upload = useForm({ version: props.selected?.version, source: null, sha256: '', reference: '', source_version: '', cluster_id: '', label: '' });
const validate = useForm({ version: props.selected?.version, reference: '', confirmed: false });
const generate = useForm({ design_sha256: '' });
const comparisonPage = ref(1);
watch(() => props.referenceDemo?.url, () => { comparisonPage.value = 1; });
const designEdit = useForm({ parent: '', color: '' });
watch(() => props.selected?.id, () => generate.reset());
const logout = useForm({});
watch(() => props.selected?.version, version => { upload.version = version; validate.version = version; });
const errors = computed(() => ({ ...create.errors, ...upload.errors, ...validate.errors, ...generate.errors, ...designEdit.errors }));
</script>

<template>
    <main class="workspace">
        <header><div><h1>Election workspace</h1><p>{{ election }} <span v-if="selected">/ Revision {{ selected.number }} / {{ selected.demonstration ? 'DEMONSTRATION' : 'Production-intended draft' }}</span></p></div><div class="operator"><p>{{ operator.name }} / {{ operator.role }}</p><button @click="logout.post('/ems/operator/logout')">Sign out</button></div></header>
        <div v-for="error in errors" :key="error" role="alert" class="error">{{ error }}</div>
        <div class="layout">
            <aside>
                <h2>Working revisions</h2>
                <Link v-if="election === '2025NLE'" href="/ems/workspace/rehearsal">Precinct rehearsal: Sinipian</Link>
                <Link v-if="election === '2025NLE'" href="/ems/workspace/fts-seal">Sinipian FTS sealing exercise</Link>
                <Link v-if="election === '2025NLE'" href="/ems/workspace/precinct-opening">Sinipian election-day opening</Link>
                <Link v-if="election === '2025NLE'" href="/ems/workspace/precinct-voting">Sinipian voting exercise</Link>
                <p v-if="!revisions.length">No working revisions.</p>
                <nav><Link v-for="revision in revisions" :key="revision.id" :href="`/ems/workspace?revision=${revision.id}`" :class="{ active: selected?.id === revision.id }">{{ revision.number }}. {{ revision.title }}<small>{{ revision.state }} / v{{ revision.version }}</small></Link></nav>
                <details v-if="administrator" :open="!revisions.length"><summary>New working revision</summary><form @submit.prevent="create.post('/ems/workspace/revisions')">
                    <label>Election title<input v-model="create.title" required maxlength="200" /></label>
                    <label>Election date<input v-model="create.election_date" type="date" required /></label>
                    <label v-if="inputSets?.length">Electoral input set
                        <select v-model="create.input_set" class="block w-full bg-zinc-800 border border-zinc-500 p-2 mt-2">
                            <option :value="null">Default election inputs</option>
                            <option v-for="set in inputSets" :key="set.id" :value="set.id">{{ set.label }}</option>
                        </select>
                    </label>
                    <label class="check"><input v-model="create.demonstration" type="checkbox" :disabled="!!create.input_set" />Demonstration data</label>
                    <p>Language: English. Additional rendering languages are not commissioned.</p>
                    <button :disabled="create.processing">Create revision</button>
                </form></details>
            </aside>
            <section v-if="selected" class="details">
                <h2>{{ selected.title }}</h2><p class="state">{{ selected.state }} / version {{ selected.version }} / {{ selected.election_date }}</p>
                <p v-if="selectedInputSet">Electoral input set: {{ inputSets?.find(set => set.id === selectedInputSet)?.label ?? selectedInputSet }}</p>
                <section v-if="referenceBallot" class="grid gap-4" :class="{ 'xl:grid-cols-2': referenceDemo }">
                    <label v-if="referenceBallot.pages" class="xl:col-span-full">
                        Ballot comparison page
                        <select v-model.number="comparisonPage" class="ml-2 bg-zinc-800 border border-zinc-500 p-2">
                            <option v-for="page in referenceBallot.pages" :key="page" :value="page">{{ page }} / {{ referenceBallot.pages }}</option>
                        </select>
                    </label>
                    <div class="min-w-0">
                        <h3>Reference ballot face</h3>
                        <p>{{ referenceBallot.label }} · Mounted demonstration reference.</p>
                        <template v-if="referenceBallot.pages">
                            <a :href="referenceBallot.url" target="_blank" rel="noopener">Open reference PDF</a>
                            <img :src="`${referenceBallot.url}?page=${comparisonPage}`" :alt="`Reference ballot page ${comparisonPage}`" class="mt-3 block w-full" />
                        </template>
                        <PdfPreview v-else :src="referenceBallot.url" />
                    </div>
                    <div v-if="referenceDemo" class="min-w-0">
                        <h3>Generated full-face demonstration</h3>
                        <p>Both pages match the mounted reference byte for byte. Not eligible for approval or compilation.</p>
                        <a :href="referenceDemo.url" target="_blank" rel="noopener">Open generated PDF</a>
                        <img :src="`${referenceDemo.url}?page=${comparisonPage}`" :alt="`Generated ballot page ${comparisonPage}`" class="mt-3 block w-full" />
                    </div>
                </section>
                <h3>Electoral source</h3>
                <dl v-if="source"><dt>Reference</dt><dd>{{ source.source_reference }} / {{ source.source_version }}</dd><dt>Cluster</dt><dd>{{ source.cluster_id }}</dd><dt>SHA-256</dt><dd>{{ source.sha256 }}</dd></dl>
                <p v-else>No source imported.</p>
                <details v-if="administrator && selected.state === 'draft'" :open="!source"><summary>{{ source ? 'Import corrected source' : 'Import source' }}</summary><form @submit.prevent="upload.post(`/ems/workspace/revisions/${selected.id}/import`)">
                    <label>Jurisdiction source JSON<input type="file" accept=".json,application/json" required @change="upload.source = $event.target.files[0]" /></label>
                    <label>Expected SHA-256<input v-model="upload.sha256" required pattern="[a-f0-9]{64}" /></label>
                    <div class="fields"><label>Source reference<input v-model="upload.reference" required maxlength="500" /></label><label>Source version<input v-model="upload.source_version" required maxlength="100" /></label><label>Cluster ID<input v-model="upload.cluster_id" required maxlength="100" /></label><label>Ballot title<input v-model="upload.label" required maxlength="200" /></label></div>
                    <button :disabled="upload.processing">Import unchanged source</button>
                </form></details>
                <form v-if="reviewer && source && selected.state === 'draft'" @submit.prevent="validate.post(`/ems/workspace/revisions/${selected.id}/validate`)">
                    <h3>Source review and package validation</h3><label>Review record reference<input v-model="validate.reference" required maxlength="500" /></label>
                    <label class="check"><input v-model="validate.confirmed" type="checkbox" required />I have reviewed the source provenance and its intended cluster scope.</label>
                    <button :disabled="validate.processing || !validate.confirmed">Validate and freeze source revision</button>
                </form>
                <p v-if="selected.state === 'validated'" class="notice">Source revision is frozen. OBT approval is a separate step.</p>
                <details v-if="administrator">
                    <summary>New ballot design version</summary>
                    <form @submit.prevent="designEdit.post(`/ems/workspace/revisions/${selected.id}/designs`, { onSuccess: () => designEdit.reset() })">
                        <label>Parent design
                            <select v-model="designEdit.parent" required class="block w-full bg-zinc-800 border border-zinc-500 p-2 mt-2">
                                <option disabled value="">Select a parent version</option>
                                <option v-for="design in designs.filter(item => item.sha256 !== referenceDesignHash)" :key="design.sha256" :value="design.sha256">{{ design.id }} / v{{ design.version }}</option>
                            </select>
                        </label>
                        <label>Contest heading color
                            <select v-model="designEdit.color" required class="block w-full bg-zinc-800 border border-zinc-500 p-2 mt-2 capitalize">
                                <option disabled value="">Select a color</option>
                                <option v-for="color in designColors" :key="color" :value="color">{{ color }}</option>
                            </select>
                        </label>
                        <button :disabled="designEdit.processing || !designEdit.parent || !designEdit.color">Save new version</button>
                    </form>
                </details>
                <form v-if="selected.state === 'validated'" @submit.prevent="generate.post(`/ems/workspace/revisions/${selected.id}/generate`)">
                    <label>Ballot design template
                        <select v-model="generate.design_sha256" required class="block w-full bg-zinc-800 border border-zinc-500 p-2 mt-2">
                            <option disabled value="">Select a design version</option>
                            <option v-for="design in designs" :key="design.sha256" :value="design.sha256">{{ design.id }} / v{{ design.version }}</option>
                        </select>
                    </label>
                    <button :disabled="generate.processing || !generate.design_sha256">{{ generate.processing ? 'Generating...' : 'Generate OBT preview' }}</button>
                </form>
                <h3>Validation records</h3><div class="table"><table><thead><tr><th>Status</th><th>Review reference</th><th>Issues</th></tr></thead><tbody><tr v-for="item in validations" :key="item.id"><td>{{ item.status }}</td><td>{{ item.review_reference }}</td><td>{{ JSON.parse(item.issues).join('; ') || 'No structural issues found' }}</td></tr></tbody></table></div>
                <h3>OBT generation</h3><div class="table"><table><thead><tr><th>Status</th><th>Bundle</th><th>Failure</th></tr></thead><tbody><tr v-for="run in runs" :key="run.id"><td>{{ run.status }}</td><td><Link v-if="run.status === 'generated'" :href="`/ems/obt/${run.bundle_id}`">Review PDF and mapping</Link><span v-else>{{ run.id }}</span></td><td>{{ run.error || '-' }}</td></tr></tbody></table></div>
                <details v-if="source"><summary>Original source bytes</summary><pre>{{ source.source_bytes }}</pre></details>
                <details><summary>Pinned package inputs</summary><pre>{{ JSON.stringify(JSON.parse(selected.dependencies), null, 2) }}</pre></details>
            </section>
            <section v-else class="details"><h2>Select a working revision</h2><p>Approved POP, rules, candidates and geographic reference inputs remain mounted package sources in this slice.</p></section>
        </div>
    </main>
</template>

<style scoped>
.workspace{min-height:100vh;background:#18181b;color:#f4f4f5;padding:24px;letter-spacing:0}header{display:flex;justify-content:space-between;gap:24px;flex-wrap:wrap;border-bottom:1px solid #52525b;padding-bottom:20px}h1{font-size:24px;font-weight:600}h2{font-size:19px;font-weight:600;margin-bottom:12px}h3{font-size:16px;font-weight:600;margin:24px 0 10px}p{margin:8px 0}.operator{text-align:right}.layout{display:grid;grid-template-columns:280px minmax(0,1fr);gap:28px;margin-top:24px}aside{border-right:1px solid #52525b;padding-right:24px}nav a{display:block;padding:12px;border-bottom:1px solid #3f3f46;color:#d4d4d8}nav a.active{border-left:3px solid #6ee7b7;background:#27272a}small{display:block;color:#a1a1aa}a{color:#67e8f9;text-decoration:underline}button{border:1px solid #6ee7b7;color:#a7f3d0;padding:9px 14px;font-weight:600;margin:8px 0}button:disabled{opacity:.5}label{display:block;margin:12px 0}input{display:block;width:100%;min-width:0;background:#27272a;color:#fafafa;border:1px solid #71717a;padding:8px;margin-top:6px}.check{display:flex;gap:10px;align-items:start}.check input{width:18px;flex-shrink:0}.fields{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}.state,.notice{color:#fde68a}dl{display:grid;grid-template-columns:120px minmax(0,1fr);gap:8px}dd{overflow-wrap:anywhere}.table{overflow:auto}table{width:100%;font-size:14px;text-align:left;border-collapse:collapse}th,td{padding:10px;border-bottom:1px solid #52525b;vertical-align:top;overflow-wrap:anywhere}th{color:#a1a1aa}details{margin:20px 0}summary{cursor:pointer;color:#67e8f9}pre{font-size:12px;overflow:auto;max-height:420px;margin-top:12px}.error{color:#fda4af;border-left:3px solid #fb7185;padding:10px;margin:12px 0}:focus-visible{outline:2px solid #67e8f9;outline-offset:3px}@media(max-width:800px){.layout{grid-template-columns:1fr}aside{border-right:0;border-bottom:1px solid #52525b;padding:0 0 20px}.fields{grid-template-columns:1fr}.operator{text-align:left}dl{grid-template-columns:1fr}}
</style>
