<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({ opening: String, status: String, serial: String, receipt: Object, closure: Object, scan: Object, electionReturn: Object, returnUrl: String, reconciliationUrl: String, evidenceBundleUrl: String, control: String, roles: Object, workspaceUrl: String, openingUrl: String, ballotUrl: String, actions: Object });
const issue = useForm({});
const redeem = useForm({ control: '' });
const spoil = useForm({ full_name: '', mobile: '', role: '', pin: '' });
const attest = () => spoil.post(props.status === 'accepted' ? props.actions.close : props.actions.spoil, { onSuccess: () => spoil.reset(), onFinish: () => spoil.reset('pin') });
const accept = useForm({ pdf: null });
const scanBallots = useForm({});
const generateReturn = useForm({});
const handoff = useForm({});
const reconciliation = ref(null);
const reconciling = ref(false);
const reconciliationError = ref('');
const retentionLabels = {
    keep_all: ['Keep all artifacts', 'Keep the complete demo run and allow a full rescan.'],
    temporary_only: ['Remove temporary files', 'Remove marked intermediates and rendering scratch. Keep finalized ballot PDFs for a full rescan.'],
    summary_only: ['Keep summary evidence only', 'Keep the exported evidence bundle. Without finalized ballot PDFs, a full rescan and retally are no longer possible.'],
};
const reconcile = async () => {
    reconciliation.value = null;
    reconciliationError.value = '';
    reconciling.value = true;
    try {
        const response = await fetch(props.reconciliationUrl, { headers: { Accept: 'application/json' } });
        if (!response.ok) throw new Error();
        reconciliation.value = await response.json();
    } catch {
        reconciliationError.value = 'Reconciliation unavailable. Check that the handoff evidence is intact.';
    } finally {
        reconciling.value = false;
    }
};
const attestReturn = useForm({ full_name: '', mobile: '', role: '', pin: '' });
const confirmReturn = () => attestReturn.transform(data => ({ ...data, return_reference: props.electionReturn.reference }))
    .post(props.actions['attest-return'], { onSuccess: () => attestReturn.reset(), onFinish: () => attestReturn.reset('pin') });
const classifications = { verified: 'Verified and counted', unreadable: 'No readable QR; not counted', duplicate_exact: 'Duplicate; not counted', conflicting: 'Conflicting evidence', invalid_scan: 'Invalid scan', wrong_context: 'Wrong election context', unaccepted: 'Not in the frozen set' };
const field = 'rounded border border-stone-500 bg-stone-900 p-2';
const button = 'justify-self-start rounded border border-teal-400 bg-stone-800 px-4 py-2 disabled:opacity-50';
</script>

<template>
    <main class="mx-auto max-w-3xl p-6 text-stone-100">
        <Link :href="workspaceUrl" class="text-cyan-200 underline">Election workspace</Link>
        <h1 class="mt-5 text-2xl font-semibold">Sinipian voting</h1>
        <p class="mb-5 text-stone-300">Cluster 10270021 / Demonstration only</p>
        <Link v-if="!opening" :href="openingUrl" class="text-cyan-200 underline">Record precinct opening</Link>
        <section v-else class="border-t border-stone-600 pt-4">
            <p v-if="serial" class="mb-4 break-all">Ballot serial: <code>{{ serial }}</code></p>
            <button v-if="['ready', 'spoiled'].includes(status)" type="button" :class="button"
                :disabled="issue.processing" @click="issue.post(props.actions.issue)">
                {{ status === 'spoiled' ? 'Issue replacement control number' : 'Issue voter control number' }}
            </button>
            <form v-if="status === 'issued'" class="grid max-w-sm gap-3" @submit.prevent="redeem.post(props.actions.redeem)">
                <p v-if="control">Issued control number: <code>{{ control }}</code></p>
                <label class="grid gap-1">Voter control number
                    <input v-model="redeem.control" :class="field" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required autocomplete="off" />
                </label>
                <p v-if="redeem.errors.control" role="alert" class="text-red-300">{{ redeem.errors.control }}</p>
                <button :class="button" :disabled="redeem.processing">Open ballot</button>
            </form>
            <div v-if="status === 'redeemed'" class="grid gap-5">
                <a :href="ballotUrl" class="text-cyan-200 underline">Download issued ballot PDF</a>
                <form class="grid gap-3" @submit.prevent="accept.post(props.actions.accept)">
                    <label class="grid gap-1">Marked ballot PDF
                        <input type="file" accept="application/pdf,.pdf" required @change="accept.pdf = $event.target.files[0] ?? null" />
                    </label>
                    <p v-if="accept.errors.pdf" role="alert" class="text-red-300">{{ accept.errors.pdf }}</p>
                    <button :class="button" :disabled="accept.processing">Accept marked ballot</button>
                </form>
            </div>
                <details v-if="status === 'accepted' || (status === 'redeemed' && serial?.endsWith('-001'))" class="my-4 border-t border-stone-600 pt-3">
                    <summary>{{ status === 'accepted' ? 'Close Polls' : 'Spoil and reissue' }}</summary>
                    <form class="mt-3 grid max-w-sm gap-3" @submit.prevent="attest">
                        <p>Officer details are self-declared and not verified.</p>
                        <label class="grid gap-1">Declared full name <input v-model.trim="spoil.full_name" :class="field" required maxlength="150" autocomplete="off" /></label>
                        <label class="grid gap-1">Mobile number <input v-model.trim="spoil.mobile" :class="field" type="tel" required maxlength="13" autocomplete="off" /></label>
                        <label class="grid gap-1">Declared role
                            <select v-model="spoil.role" :class="field" required>
                                <option value="" disabled>Select role</option>
                                <option v-for="(label, role) in roles" :key="role" :value="role">{{ label }}</option>
                            </select>
                        </label>
                        <label class="grid gap-1">PIN <input v-model="spoil.pin" :class="field" type="password" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" required autocomplete="off" /></label>
                        <p v-for="(error, key) in spoil.errors" :key="key" role="alert" class="text-red-300">{{ error }}</p>
                        <button :class="button" :disabled="spoil.processing">{{ status === 'accepted' ? 'Attest and close polls' : 'Record spoil attestation' }}</button>
                    </form>
                </details>
            <div v-if="receipt" role="status" class="break-words border-l-2 border-teal-400 pl-3">
                Ballot accepted. Receipt: <code>{{ receipt.acceptance_id }}</code>
            </div>
            <section v-if="closure" class="mt-5 border-t border-stone-600 pt-4">
                <h2 class="text-lg font-semibold">Polls closed</h2>
                <p>Ledger frozen for scanning.</p>
                <dl class="my-3 grid grid-cols-[auto_1fr] gap-x-5 gap-y-2">
                    <dt>Issued</dt><dd>{{ closure.issued }}</dd>
                    <dt>Spoiled</dt><dd>{{ closure.spoiled }}</dd>
                    <dt>Accepted</dt><dd>{{ closure.accepted }}</dd>
                    <dt>Close certificate SHA-256</dt><dd class="break-all"><code>{{ closure.certificate_sha256 }}</code></dd>
                </dl>
            </section>
            <section v-if="closure" class="mt-5 grid gap-3 border-t border-stone-600 pt-4">
                <h2 class="text-lg font-semibold">Scan and Tally</h2>
                <button v-if="!electionReturn?.attestation_receipt" type="button" :class="button" :disabled="scanBallots.processing || generateReturn.processing || attestReturn.processing" @click="scanBallots.post(actions.scan)">
                    {{ scanBallots.processing ? 'Scanning saved PDFs' : scan ? 'Scan again' : 'Scan saved PDFs' }}
                </button>
                <template v-if="scan">
                    <p role="status" :class="scan.reconciled ? 'text-teal-200' : 'text-red-300'">
                        {{ scan.reconciled ? 'Scan tally reconciled' : 'Scan does not reconcile; tally withheld' }}.
                        {{ scan.verified }} / {{ scan.accepted }} accepted ballots verified.
                    </p>
                    <table class="w-full table-fixed border-collapse text-left">
                        <caption class="pb-2 text-left">Scan events</caption>
                        <thead><tr class="border-b border-stone-600"><th scope="col" class="p-2">PDF</th><th scope="col" class="p-2">Result</th></tr></thead>
                        <tbody><tr v-for="(event, index) in scan.events" :key="index" class="border-b border-stone-700">
                            <td class="break-all p-2">{{ event.serial ?? 'No verified serial' }}</td>
                            <td class="p-2">{{ classifications[event.classification] ?? event.classification }}</td>
                        </tr></tbody>
                    </table>
                    <table v-if="scan.reconciled" class="w-full table-fixed border-collapse text-left">
                        <caption class="pb-2 text-left">Reconciled scan tally</caption>
                        <thead><tr class="border-b border-stone-600"><th scope="col" class="p-2">Candidate code</th><th scope="col" class="w-20 p-2 text-right">Votes</th></tr></thead>
                        <tbody><tr v-for="(votes, code) in scan.tally" :key="code" class="border-b border-stone-700">
                            <td class="break-all p-2">{{ code }}</td><td class="p-2 text-right">{{ votes }}</td>
                        </tr></tbody>
                    </table>
                </template>
            </section>
            <section v-if="scan?.reconciled" class="mt-5 grid gap-3 border-t border-stone-600 pt-4">
                <h2 class="text-lg font-semibold">Election Return</h2>
                <template v-if="electionReturn">
                    <p role="status" class="text-teal-200">Truth QR read-back verified: precinct and totals match.</p>
                    <a :href="returnUrl" target="_blank" rel="noopener" class="text-teal-200 underline">Open verified Election Return PDF</a>
                    <p v-if="electionReturn.attestation_receipt" role="status" class="break-all text-teal-200">
                        Demo BEI attestation recorded. Receipt: <code>{{ electionReturn.attestation_receipt }}</code>
                    </p>
                    <section v-if="electionReturn.attestation_receipt" class="grid gap-2">
                        <h3 class="font-semibold">Simulated CCS handoff</h3>
                        <p v-if="electionReturn.ccs" role="status" class="break-words text-teal-200">
                            CCS verified {{ electionReturn.ccs.qr_parts }} QR parts for cluster {{ electionReturn.ccs.cluster }}.
                            Accepted ballots: {{ electionReturn.ccs.accepted }}. Receipt: <code>{{ electionReturn.ccs.receipt }}</code>
                        </p>
                        <button v-else type="button" :class="button" :disabled="handoff.processing" @click="handoff.post(actions.handoff)">
                            {{ handoff.processing ? 'Verifying received Return' : 'Hand off to simulated CCS' }}
                        </button>
                    </section>
                    <section v-if="electionReturn.ccs" class="grid gap-2 border-t border-stone-600 pt-3">
                        <h3 class="font-semibold">Post-handoff reconciliation</h3>
                        <button type="button" :class="button" :disabled="reconciling" @click="reconcile">Check reconciliation</button>
                        <p v-if="reconciliationError" role="alert" class="text-red-300">{{ reconciliationError }}</p>
                        <template v-if="reconciliation">
                            <p role="status" class="text-teal-200">Frozen ledger, scan tally, attested Return and CCS receipt match.</p>
                            <p>{{ reconciliation.ballots.issued }} issued · {{ reconciliation.ballots.spoiled }} spoiled · {{ reconciliation.ballots.verified }} verified</p>
                            <ul v-if="Object.keys(reconciliation.excluded_scans).length">
                                <li v-for="(count, kind) in reconciliation.excluded_scans" :key="kind">{{ count }} · {{ classifications[kind] ?? kind }}</li>
                            </ul>
                            <p>Not tested: physical paper read-back or live CCS transmission.</p>
                            <a :href="reconciliationUrl" target="_blank" rel="noopener" class="text-teal-200 underline">Open reconciliation JSON</a>
                            <a :href="evidenceBundleUrl" class="text-teal-200 underline">Download rehearsal evidence ZIP</a>
                            <details v-if="reconciliation.retention_offer" class="border-t border-stone-600 pt-3">
                                <summary class="font-semibold">Demo artifact retention options</summary>
                                <p class="mt-2">Preview only. All artifacts are kept; cleanup is not available.</p>
                                <p class="mt-2">Full-turnout reference: {{ reconciliation.retention_offer.full_turnout_benchmark.ballots }} ballots used about
                                    {{ reconciliation.retention_offer.full_turnout_benchmark.observed_mib.toLocaleString() }} MiB, of which
                                    {{ reconciliation.retention_offer.full_turnout_benchmark.temporary_mib.toLocaleString() }} MiB was temporary.
                                    Allow {{ reconciliation.retention_offer.full_turnout_benchmark.recommended_free_gib }} GiB free for a future run.</p>
                                <dl class="mt-3 grid gap-1">
                                    <template v-for="option in reconciliation.retention_offer.options" :key="option.id">
                                        <dt class="font-medium">{{ retentionLabels[option.id][0] }}{{ option.id === reconciliation.retention_offer.default ? ' (default)' : '' }}</dt>
                                        <dd class="mb-2">{{ retentionLabels[option.id][1] }}{{ option.requires_verified_export ? ' Verify the export before any future cleanup.' : '' }}</dd>
                                    </template>
                                </dl>
                            </details>
                        </template>
                    </section>
                    <details v-if="!electionReturn.attestation_receipt">
                        <summary>BEI attestation</summary>
                        <form class="mt-3 grid max-w-sm gap-3" @submit.prevent="confirmReturn">
                            <p>Officer details are self-declared and not verified.</p>
                            <label class="grid gap-1">Declared full name <input v-model.trim="attestReturn.full_name" :class="field" required maxlength="150" autocomplete="off" /></label>
                            <label class="grid gap-1">Mobile number <input v-model.trim="attestReturn.mobile" :class="field" type="tel" required maxlength="13" autocomplete="off" /></label>
                            <label class="grid gap-1">Declared role
                                <select v-model="attestReturn.role" :class="field" required>
                                    <option value="" disabled>Select role</option>
                                    <option v-for="(label, role) in roles" :key="role" :value="role">{{ label }}</option>
                                </select>
                            </label>
                            <label class="grid gap-1">PIN <input v-model="attestReturn.pin" :class="field" type="password" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" required autocomplete="off" /></label>
                            <p v-for="(error, key) in attestReturn.errors" :key="key" role="alert" class="text-red-300">{{ error }}</p>
                            <button :class="button" :disabled="attestReturn.processing || scanBallots.processing">Attest to verified Return</button>
                        </form>
                    </details>
                </template>
                <button v-else type="button" :class="button" :disabled="generateReturn.processing || scanBallots.processing" @click="generateReturn.post(actions.return)">
                    {{ generateReturn.processing ? 'Generating and verifying' : 'Generate Election Return' }}
                </button>
            </section>
        </section>
    </main>
</template>
