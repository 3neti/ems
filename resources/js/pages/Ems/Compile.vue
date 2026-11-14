<script setup>
import { useForm } from '@inertiajs/vue3';

const props = defineProps({ electionId: String, inputs: Object, result: Object, batch: Object, error: String });
const previewForm = useForm({});
const compileForm = useForm({ precinct_id: '', ballot_style_id: '' });
const batchForm = useForm({ precinct_ids: '' });

function preview() { previewForm.post('/ems/compile/preview'); }
function compile() { compileForm.post('/ems/compile'); }
function compileBatch() { batchForm.post('/ems/compile/batch'); }
</script>

<template>
    <main class="min-h-screen px-6 py-10 lg:px-12">
        <div class="mx-auto max-w-6xl space-y-8">
            <header class="flex flex-wrap items-end justify-between gap-4 border-b border-slate-800 pb-6">
                <div><p class="text-xs font-semibold uppercase tracking-[0.2em] text-cyan-400">EMS compilation ceremony</p><h1 class="mt-2 text-3xl font-semibold">Precinct package compiler</h1><p class="mt-2 text-slate-400">Election: {{ electionId }}</p></div>
                <form method="post" action="/ems/operator/logout"><button class="border border-slate-700 px-3 py-2 text-sm text-slate-300">Exit</button></form>
            </header>
            <section class="grid gap-6 lg:grid-cols-[1fr_1fr]">
                <div class="border border-slate-800 bg-slate-900 p-6">
                    <h2 class="text-lg font-semibold">Verify mounted inputs</h2>
                    <p class="mt-2 text-sm text-slate-400">The compiler requires an approved POP snapshot and matching rules, candidates, and OBT manifest.</p>
                    <button class="mt-5 bg-cyan-400 px-4 py-2 font-semibold text-slate-950" @click="preview">Verify inputs</button>
                    <pre v-if="inputs" class="mt-5 overflow-auto text-xs text-emerald-300">{{ JSON.stringify(inputs, null, 2) }}</pre>
                    <p v-if="error" class="mt-5 border border-rose-900 bg-rose-950/30 p-3 text-sm text-rose-300">{{ error }}</p>
                </div>
                <div class="border border-slate-800 bg-slate-900 p-6">
                    <h2 class="text-lg font-semibold">Compile one precinct</h2>
                    <div class="mt-5 space-y-4">
                        <input v-model="compileForm.precinct_id" placeholder="Precinct ID" class="w-full border border-slate-700 bg-slate-950 px-3 py-2" />
                        <input v-model="compileForm.ballot_style_id" placeholder="Ballot style ID (optional)" class="w-full border border-slate-700 bg-slate-950 px-3 py-2" />
                        <button class="bg-emerald-400 px-4 py-2 font-semibold text-slate-950" @click="compile">Compile package</button>
                    </div>
                </div>
            </section>
            <section class="border border-slate-800 bg-slate-900 p-6">
                <h2 class="text-lg font-semibold">Compile batch</h2>
                <p class="mt-2 text-sm text-slate-400">Enter one established precinct ID per line. The compiler sorts IDs and reports independent failures.</p>
                <textarea v-model="batchForm.precinct_ids" rows="4" class="mt-4 w-full border border-slate-700 bg-slate-950 px-3 py-2" placeholder="P-001&#10;P-002"></textarea>
                <button class="mt-4 border border-cyan-400 px-4 py-2 text-cyan-300" @click="compileBatch">Compile batch</button>
                <pre v-if="batch" class="mt-5 overflow-auto text-xs text-slate-300">{{ JSON.stringify(batch, null, 2) }}</pre>
            </section>
            <section v-if="result" class="border border-emerald-800 bg-emerald-950/20 p-6">
                <h2 class="text-lg font-semibold text-emerald-300">Compilation prepared</h2>
                <pre class="mt-4 overflow-auto text-xs text-emerald-200">{{ JSON.stringify(result, null, 2) }}</pre>
            </section>
        </div>
    </main>
</template>
