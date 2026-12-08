<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import { canvassingContext } from '../../ems/canvassing-context';

const props = defineProps({ namedAccess: Boolean, electionId: String, inputs: Object, result: Object, batch: Object, error: String });
const canvassing = computed(() => canvassingContext(props.electionId, props.result?.summary));
const previewForm = useForm({});
const compileForm = useForm({ clustered_precinct_id: '', ballot_style_id: '' });
const batchForm = useForm({ precinct_ids: '' });
const geographicHierarchy = computed(() => {
    const summary = props.result?.summary;
    if (!summary || summary.mode !== 'domestic') return [];
    return [
        { label: 'Clustered precinct', value: summary.clustered_precinct_id },
        ...['Barangay', 'City / municipality', 'Province', 'Region'].map(label => ({ label, value: summary.location[label] })),
        { label: 'Country', value: 'Philippines' },
    ];
});

function preview() { previewForm.post('/ems/compile/preview'); }
function compile() { compileForm.post('/ems/compile'); }
function compileBatch() { batchForm.post('/ems/compile/batch'); }
</script>

<template>
    <main class="min-h-screen px-6 py-10 lg:px-12">
        <div class="mx-auto max-w-6xl space-y-8">
            <header class="flex flex-wrap items-end justify-between gap-4 border-b border-slate-800 pb-6">
                <div><p class="text-xs font-semibold uppercase tracking-[0.2em] text-cyan-400">EMS compilation ceremony</p><h1 class="mt-2 text-3xl font-semibold">Precinct package compiler</h1><p class="mt-2 text-slate-400">Election: {{ electionId }}</p></div>
                <Link href="/ems/operator/logout" method="post" as="button" class="border border-slate-700 px-3 py-2 text-sm text-slate-300">Exit</Link>
            </header>
            <Link href="/ems/obt" class="inline-block text-cyan-300 underline">Review ballot template and bind approved OBT</Link>
            <Link v-if="namedAccess" href="/ems/workspace" class="inline-block text-emerald-300 underline">Election workspace</Link>
            <section v-if="!namedAccess" class="grid gap-6 lg:grid-cols-[1fr_1fr]">
                <div class="border border-slate-800 bg-slate-900 p-6">
                    <h2 class="text-lg font-semibold">Verify mounted inputs</h2>
                    <p class="mt-2 text-sm text-slate-400">The compiler requires an approved POP snapshot and matching rules, candidates, and OBT manifest.</p>
                    <button class="mt-5 bg-cyan-400 px-4 py-2 font-semibold text-slate-950" @click="preview">Verify inputs</button>
                    <pre v-if="inputs" class="mt-5 overflow-auto text-xs text-emerald-300">{{ JSON.stringify(inputs, null, 2) }}</pre>
                    <p v-if="error" class="mt-5 border border-rose-900 bg-rose-950/30 p-3 text-sm text-rose-300">{{ error }}</p>
                </div>
                <div class="border border-slate-800 bg-slate-900 p-6">
                    <h2 class="text-lg font-semibold">Compile one cluster</h2>
                    <div class="mt-5 space-y-4">
                        <label class="block text-sm" for="cluster-id">Clustered precinct ID</label>
                        <input id="cluster-id" v-model="compileForm.clustered_precinct_id" placeholder="7080003" class="w-full border border-slate-700 bg-slate-950 px-3 py-2" />
                        <input v-model="compileForm.ballot_style_id" placeholder="Ballot style ID (optional)" class="w-full border border-slate-700 bg-slate-950 px-3 py-2" />
                        <button :disabled="compileForm.processing" :aria-busy="compileForm.processing" class="bg-emerald-400 px-4 py-2 font-semibold text-slate-950 disabled:opacity-60" @click="compile">{{ compileForm.processing ? 'Compiling…' : 'Compile package' }}</button>
                        <div v-if="result && !compileForm.processing" role="status" class="text-sm text-emerald-300">
                            <p v-if="result.packages" class="font-semibold">{{ result.packages.length }} packages ready for cluster {{ result.summary.clustered_precinct_id }}.</p>
                            <p v-else class="font-semibold">Package ready for precinct {{ result.package.precinct_id }}.</p>
                            <p class="mt-2 break-all">{{ result.compilation_hash }}</p>
                            <a href="#compilation-result" class="mt-2 inline-block underline">View package details</a>
                        </div>
                        <p v-if="error && !compileForm.processing" role="alert" class="text-sm text-rose-300">{{ error }}</p>
                    </div>
                </div>
            </section>
            <section v-if="result?.summary" id="compilation-result" class="border-t border-slate-700 py-6">
                <h2 class="text-xl font-semibold">Precinct Summary</h2>
                <p v-if="result.summary.demonstration" class="mt-2 text-amber-300">Demonstration ballot style, contests and candidates. {{ result.approved_obt ? 'Bound to the reviewed OBT.' : 'OBT hash is a placeholder.' }}</p>
                <p v-if="result.summary.selection === 'cluster'" class="mt-3 text-emerald-300">Unique cluster selected: {{ result.summary.clustered_precinct_id }}.</p>
                <p v-else-if="result.summary.matching_clusters > 1" role="alert" class="mt-3 text-amber-300">Precinct ID is ambiguous. Select a clustered precinct ID.</p>
                <dl class="mt-5 grid gap-x-8 gap-y-4 sm:grid-cols-2 lg:grid-cols-3">
                    <div v-for="(value, label) in result.summary.location" :key="label"><dt class="text-sm text-slate-400">{{ label }}</dt><dd class="break-words">{{ value }}</dd></div>
                    <div><dt class="text-sm text-slate-400">Polling place</dt><dd class="break-words">{{ result.summary.polling_place }}</dd></div>
                    <div><dt class="text-sm text-slate-400">Clustered precinct</dt><dd>{{ result.summary.clustered_precinct_id }}</dd></div>
                    <div><dt class="text-sm text-slate-400">Registered voters (whole cluster)</dt><dd>{{ result.summary.registered_voters.toLocaleString() }}</dd></div>
                    <div><dt class="text-sm text-slate-400">Constituent precincts</dt><dd class="break-words">{{ result.summary.constituent_precincts.join(', ') }}</dd></div>
                    <div><dt class="text-sm text-slate-400">Ballot style</dt><dd>{{ result.summary.ballot_style_id }}</dd></div>
                    <div><dt class="text-sm text-slate-400">Voting mode</dt><dd>{{ result.summary.mode }}</dd></div>
                </dl>
                <div class="mt-6 border-t border-slate-800 pt-4">
                    <h3 class="font-semibold">Geographic Hierarchy</h3>
                    <p class="mt-1 text-sm text-slate-400">Geographic context only. This is not an approved transmission or canvassing route.</p>
                    <ol v-if="geographicHierarchy.length" aria-label="Geographic hierarchy from cluster to country" class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <li v-for="(level, index) in geographicHierarchy" :key="level.label" class="min-w-0 border-l-2 border-cyan-700 pl-3">
                            <p class="text-xs text-slate-400">{{ index + 1 }}. {{ level.label }}</p>
                            <p class="break-words font-medium">{{ level.value || 'Not supplied in POP' }}</p>
                        </li>
                    </ol>
                    <p v-else class="mt-3 text-sm text-slate-300">Domestic geographic hierarchy does not apply to this operational group.</p>
                    <div class="mt-6 border-t border-slate-800 pt-4">
                        <h3 class="font-semibold">Canvassing authorities and delivery recipients</h3>
                        <template v-if="canvassing">
                            <p class="mt-2 text-sm text-amber-300">2025 source-backed reference for Santa Teresita, Batangas. Not an approved 2028 routing configuration.</p>
                            <p class="mt-2 text-sm text-slate-400">These describe jurisdiction and successive canvass artifacts. They do not mean the same precinct return is forwarded through every level. The mounted demonstration contests remain separate.</p>
                            <div class="mt-4 overflow-x-auto">
                                <table class="w-full text-left text-sm">
                                    <thead class="text-slate-400"><tr><th class="p-2">Authority</th><th class="p-2">Incoming artifact</th><th class="p-2">Scope</th></tr></thead>
                                    <tbody><tr v-for="row in canvassing.authorities" :key="row.authority" class="border-t border-slate-800"><td class="p-2 align-top">{{ row.authority }}</td><td class="p-2 align-top">{{ row.artifact }}</td><td class="p-2 align-top">{{ row.scope }}</td></tr></tbody>
                                </table>
                            </div>
                            <h4 class="mt-4 font-medium">Additional direct result recipients</h4>
                            <ul class="mt-2 list-disc pl-5 text-sm"><li v-for="recipient in canvassing.recipients" :key="recipient">{{ recipient }}</li></ul>
                            <p class="mt-2 text-sm text-amber-300">Partial recipient list. Complete amended delivery instructions and named recipient assignments still require verification.</p>
                            <ul class="mt-4 space-y-2 text-sm"><li v-for="source in canvassing.sources" :key="source.url"><a :href="source.url" target="_blank" rel="noopener noreferrer" class="text-cyan-300 underline">{{ source.title }}</a></li></ul>
                        </template>
                        <p v-else class="mt-2 text-sm text-slate-400">Authorities and recipient rules have not yet been verified for this election and locality.</p>
                        <dl class="mt-4 grid gap-4 sm:grid-cols-2">
                            <div><dt class="text-sm text-slate-400">Operational endpoints and recipient credentials</dt><dd>Awaiting deployment configuration</dd></div>
                            <div><dt class="text-sm text-slate-400">Routing configuration approval</dt><dd>Pending</dd></div>
                        </dl>
                    </div>
                </div>
                <h3 class="mt-6 font-semibold">Mounted contests and candidates</h3>
                <div v-for="contest in result.summary.contests" :key="contest.code" class="mt-3 border-t border-slate-800 pt-3">
                    <p class="font-medium">{{ contest.title }} <span class="text-sm text-slate-400">· Select up to {{ contest.maximum_selections }}</span></p>
                    <ul class="mt-2 grid gap-2 sm:grid-cols-2"><li v-for="candidate in contest.candidates" :key="candidate.code">{{ candidate.name }} <span class="text-sm text-slate-400">({{ candidate.code }})</span></li></ul>
                </div>
                <details class="mt-6 border-t border-slate-800 pt-4">
                    <summary class="cursor-pointer text-cyan-300">Source evidence and technical details</summary>
                    <p class="mt-3 text-sm">POP status: {{ result.summary.pop_status }} · Source: {{ result.summary.source_reference }}</p>
                    <p class="text-sm">Worksheet: {{ result.summary.source.sheet }} · Row: {{ result.summary.source.row_number }}</p>
                    <pre class="mt-4 overflow-auto text-xs text-slate-300">{{ JSON.stringify(result, null, 2) }}</pre>
                </details>
            </section>
            <section v-if="!namedAccess" class="border border-slate-800 bg-slate-900 p-6">
                <h2 class="text-lg font-semibold">Compile batch</h2>
                <p class="mt-2 text-sm text-slate-400">Enter one established precinct ID per line. The compiler sorts IDs and reports independent failures.</p>
                <textarea v-model="batchForm.precinct_ids" rows="4" class="mt-4 w-full border border-slate-700 bg-slate-950 px-3 py-2" placeholder="P-001&#10;P-002"></textarea>
                <button class="mt-4 border border-cyan-400 px-4 py-2 text-cyan-300" @click="compileBatch">Compile batch</button>
                <pre v-if="batch" class="mt-5 overflow-auto text-xs text-slate-300">{{ JSON.stringify(batch, null, 2) }}</pre>
            </section>
        </div>
    </main>
</template>
