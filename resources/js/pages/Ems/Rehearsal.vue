<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import { computed, onUnmounted, ref, watch } from 'vue';

const props = defineProps({ step: Number, evidence: Object, workspaceUrl: String, advanceUrl: String, returnUrl: String });
const steps = ['Import', 'Final Testing and Sealing', 'Open Polls', 'Voting', 'Close Polls', 'Scan and Tally', 'Election Return'];
const form = useForm({ step: props.step, restart: false });
const cursor = ref(0);
const playing = ref(false);
let timer;
const frames = computed(() => props.evidence.events ?? props.evidence.scans ?? []);
const replay = computed(() => [3, 5].includes(props.step));
const complete = computed(() => cursor.value === frames.value.length);
const visible = computed(() => frames.value.slice(0, cursor.value));
const latest = computed(() => visible.value.at(-1));
const count = (key, value) => visible.value.filter(event => event[key] === value).length;
const tally = computed(() => {
    const totals = new Map();
    for (const event of visible.value) {
        for (const code of event.codes ?? []) totals.set(code, (totals.get(code) ?? 0) + 1);
    }
    return [...totals].sort(([a], [b]) => a.localeCompare(b));
});
const time = computed(() => {
    const minutes = (latest.value?.minute_after_open ?? 0) + 7 * 60;
    return [Math.floor(minutes / 60), minutes % 60].map(value => String(value).padStart(2, '0')).join(':');
});
function pause() {
    clearInterval(timer);
    playing.value = false;
}
function next() {
    cursor.value = Math.min(cursor.value + 1, frames.value.length);
    if (complete.value) pause();
}
function play() {
    if (complete.value || playing.value) return;
    playing.value = true;
    timer = setInterval(next, props.step === 5 ? 40 : 45);
}
function fast() {
    pause();
    cursor.value = frames.value.length;
}
function advance(restart = false) {
    pause();
    form.step = props.step;
    form.restart = restart;
    form.post(props.advanceUrl);
}
watch(() => props.step, () => { pause(); cursor.value = 0; });
onUnmounted(pause);
</script>

<template>
    <main class="rehearsal">
        <header>
            <Link :href="workspaceUrl">Election workspace</Link>
            <h1>Sinipian precinct rehearsal</h1>
            <p>10270021 / Santa Teresita, Batangas / Historical demonstration replay</p>
        </header>
        <div class="ceremonies">
            <ol aria-label="Ceremony progression">
                <li v-for="(label, index) in steps" :key="label" :aria-current="index === step ? 'step' : undefined">
                    <span class="step-index">{{ index + 1 }}</span><span>{{ label }}<small>{{ index < step ? 'Reviewed' : index === step ? 'Current' : 'Pending' }}</small></span>
                </li>
            </ol>
            <section class="stage">
                <h2>{{ steps[step] }}</h2>
                <dl v-if="step === 0"><dt>Prepared precincts</dt><dd>{{ evidence.precincts.join(', ') }}</dd><dt>Approved demo OBT SHA-256</dt><dd><code>{{ evidence.obtSha256 }}</code></dd></dl>
                <dl v-if="step === 1"><dt>FTS ballots reconciled</dt><dd>{{ evidence.verified }}</dd><dt>Seal</dt><dd>Simulated seal recorded</dd></dl>
                <dl v-if="step === 2"><dt>Accepted ballots at opening</dt><dd>{{ evidence.accepted }}</dd><dt>Election-day serial prefix</dt><dd><code>{{ evidence.serial_prefix }}</code></dd></dl>
                <dl v-if="step === 3">
                    <dt>Simulated time</dt><dd>{{ time }}</dd>
                    <dt>Arrived</dt><dd>{{ count('event', 'arrived') }} / {{ evidence.voters }}</dd>
                    <dt>Issued</dt><dd>{{ count('event', 'issued') }}</dd>
                    <dt>Accepted</dt><dd>{{ count('event', 'accepted') }}</dd>
                    <dt>Spoiled</dt><dd>{{ count('event', 'spoiled') }}</dd>
                    <dt>Receipt retries</dt><dd>{{ count('event', 'lost_acknowledgement_retry') }}</dd>
                </dl>
                <dl v-if="step === 4"><dt>Frozen accepted ballots</dt><dd>{{ evidence.frozen }}</dd><dt>Close certificate SHA-256</dt><dd><code>{{ evidence.closeSha256 }}</code></dd></dl>
                <dl v-if="step === 5"><dt>Verified ballots</dt><dd>{{ count('classification', 'verified') }}</dd><dt>Duplicate scans excluded</dt><dd>{{ count('classification', 'duplicate_exact') }}</dd></dl>
                <div v-if="replay" class="controls">
                    <button type="button" :disabled="complete || playing" @click="play">Play</button>
                    <button type="button" :disabled="!playing" @click="pause">Pause</button>
                    <button type="button" :disabled="complete || playing" @click="next">Next event</button>
                    <button type="button" :disabled="complete" @click="fast">Run fast</button>
                    <span>{{ cursor }} / {{ frames.length }}</span>
                </div>
                <p v-if="latest" class="event"><code>{{ latest.ballot_serial ?? latest.voter_session }}</code> / {{ (latest.classification ?? latest.event).replaceAll('_', ' ') }}</p>
                <div v-if="step === 5" class="tally">
                    <table v-if="tally.length"><caption>{{ complete ? 'Reconciled scan tally' : 'Running provisional scan tally' }}</caption>
                        <thead><tr><th scope="col">Candidate code</th><th scope="col">Votes</th></tr></thead>
                        <tbody><tr v-for="[code, total] in tally" :key="code"><td>{{ code }}</td><td>{{ total }}</td></tr></tbody>
                    </table>
                </div>
                <template v-if="step === 6">
                    <dl><dt>Verified ballots</dt><dd>{{ evidence.accepted }}</dd><dt>Signed QR parts verified</dt><dd>{{ evidence.parts }}</dd><dt>Return PDF SHA-256</dt><dd><code>{{ evidence.sha256 }}</code></dd></dl>
                    <a class="return" :href="returnUrl" target="_blank" rel="noopener">Open verified Election Return PDF</a>
                </template>
                <footer>
                    <button v-if="step < 6" type="button" :disabled="form.processing || (replay && !complete)" @click="advance()">Next: {{ steps[step + 1] }}</button>
                    <button v-if="step > 0" type="button" :disabled="form.processing" @click="advance(true)">Restart replay</button>
                </footer>
            </section>
        </div>
    </main>
</template>

<style scoped>
.rehearsal { max-width: 1120px; margin: auto; padding: 24px; color: #e5e7eb; }
header { margin-bottom: 20px; }
a { color: #8ad7ec; text-decoration: underline; }
h1 { font-size: 26px; margin-top: 10px; }
h2 { font-size: 20px; margin-bottom: 16px; }
.ceremonies { display: grid; grid-template-columns: minmax(180px, 240px) minmax(0, 1fr); gap: 24px; }
ol { list-style: none; padding: 0; margin: 0; }
li { display: flex; align-items: baseline; gap: 10px; padding: 8px 12px; border-left: 2px solid #524e4a; }
li[aria-current] { border-color: #5eead4; background: #17322f; }
.step-index { color: #99f6e4; }
small { display: block; color: #c2bcb6; }
.stage { border-top: 1px solid #57534e; padding-top: 12px; }
dl { display: grid; grid-template-columns: minmax(135px, 1fr) minmax(0, 2fr); gap: 8px 14px; margin-bottom: 16px; }
dd { margin: 0; overflow-wrap: anywhere; }
dt { color: #bdb8b1; }
.controls, footer { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin: 16px 0; }
button { border: 1px solid #78716c; border-radius: 4px; padding: 6px 10px; background: #292524; }
button:disabled { opacity: .48; }
footer button:first-child { border-color: #2dd4bf; }
.event { min-height: 24px; overflow-wrap: anywhere; }
.tally { max-height: 350px; overflow: auto; }
table { width: 100%; border-collapse: collapse; text-align: left; }
caption { text-align: left; padding: 6px 0; }
th, td { padding: 6px 8px; border-bottom: 1px solid #44403c; overflow-wrap: anywhere; }
th:last-child, td:last-child { text-align: right; }
@media (max-width: 650px) {
    .rehearsal { padding: 14px; }
    .ceremonies { grid-template-columns: 1fr; }
    ol { display: grid; grid-template-columns: 1fr 1fr; }
}
</style>
