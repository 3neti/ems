<script setup>
import { Link, useForm } from '@inertiajs/vue3';

const props = defineProps({ opening: String, status: String, serial: String, receipt: Object, control: String, roles: Object, workspaceUrl: String, openingUrl: String, ballotUrl: String, actions: Object });
const issue = useForm({});
const redeem = useForm({ control: '' });
const spoil = useForm({ full_name: '', mobile: '', role: '', pin: '' });
const accept = useForm({ pdf: null });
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
                <details v-if="serial?.endsWith('-001')" class="border-t border-stone-600 pt-3">
                    <summary>Spoil and reissue</summary>
                    <form class="mt-3 grid max-w-sm gap-3" @submit.prevent="spoil.post(props.actions.spoil, { onFinish: () => spoil.reset('pin') })">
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
                        <button :class="button" :disabled="spoil.processing">Record spoil attestation</button>
                    </form>
                </details>
            </div>
            <div v-if="receipt" role="status" class="break-words border-l-2 border-teal-400 pl-3">
                Ballot accepted. Receipt: <code>{{ receipt.acceptance_id }}</code>
            </div>
        </section>
    </main>
</template>
