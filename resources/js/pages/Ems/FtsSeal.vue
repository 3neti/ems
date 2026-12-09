<script setup>
import { Link, useForm } from '@inertiajs/vue3';

const props = defineProps({ evidence: Object, roles: Object, receipt: String, submitUrl: String, workspaceUrl: String });
const form = useForm({ full_name: '', mobile: '', role: '', pin: '' });

function submit() {
    form.post(props.submitUrl, {
        onSuccess: () => form.reset(),
        onFinish: () => form.reset('pin'),
    });
}
</script>

<template>
    <main class="mx-auto max-w-3xl p-6 text-stone-100">
        <Link :href="workspaceUrl" class="text-cyan-200 underline">Election workspace</Link>
        <header class="my-5">
            <h1 class="text-2xl font-semibold">Sinipian FTS sealing</h1>
            <p class="mt-1 text-stone-300">Cluster 10270021 / Demonstration only</p>
        </header>
        <section class="border-t border-stone-600 pt-4">
            <h2 class="text-lg font-semibold">Officer attestation</h2>
            <p class="my-3">{{ evidence.verified }} test ballots reconciled. Identity is self-declared and not verified.</p>
            <p v-if="receipt" role="status" class="my-4 break-words border-l-2 border-teal-400 pl-3">
                Demo attestation recorded. Reference: <code>{{ receipt }}</code>
            </p>
            <form v-else class="grid max-w-sm gap-4" @submit.prevent="submit">
                <label class="grid gap-1">Declared full name
                    <input v-model.trim="form.full_name" type="text" autocomplete="off" maxlength="150" required class="rounded border border-stone-500 bg-stone-900 p-2" />
                    <span v-if="form.errors.full_name" role="alert" class="text-red-300">{{ form.errors.full_name }}</span>
                </label>
                <label class="grid gap-1">Mobile number
                    <input v-model.trim="form.mobile" type="tel" inputmode="tel" autocomplete="off" maxlength="13" required class="rounded border border-stone-500 bg-stone-900 p-2" />
                    <span v-if="form.errors.mobile" role="alert" class="text-red-300">{{ form.errors.mobile }}</span>
                </label>
                <label class="grid gap-1">Declared role
                    <select v-model="form.role" required class="rounded border border-stone-500 bg-stone-900 p-2">
                        <option value="" disabled>Select role</option>
                        <option v-for="(label, role) in roles" :key="role" :value="role">{{ label }}</option>
                    </select>
                    <span v-if="form.errors.role" role="alert" class="text-red-300">{{ form.errors.role }}</span>
                </label>
                <label class="grid gap-1">PIN
                    <input v-model="form.pin" type="password" inputmode="numeric" autocomplete="off" pattern="[0-9]{4}" maxlength="4" required aria-describedby="pin-note" class="rounded border border-stone-500 bg-stone-900 p-2" />
                    <span id="pin-note" class="text-sm text-stone-300">Last four digits of the mobile number.</span>
                    <span v-if="form.errors.pin" role="alert" class="text-red-300">{{ form.errors.pin }}</span>
                </label>
                <button type="submit" :disabled="form.processing" class="justify-self-start rounded border border-teal-400 bg-stone-800 px-4 py-2 disabled:opacity-50">Record demo seal attestation</button>
            </form>
        </section>
    </main>
</template>
