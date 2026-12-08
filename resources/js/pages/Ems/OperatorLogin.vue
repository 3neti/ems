<script setup>
import { useForm } from '@inertiajs/vue3';

defineProps({ namedAccess: Boolean });
const form = useForm({ token: '', email: '', password: '' });
</script>

<template>
    <main class="flex min-h-screen items-center justify-center px-6">
        <form class="w-full max-w-sm space-y-6 border border-slate-800 bg-slate-900 p-8" @submit.prevent="form.post('/ems/operator/login')">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.2em] text-cyan-400">EMS operator gate</p>
                <h1 class="mt-2 text-2xl font-semibold">Election package compiler</h1>
                <p class="mt-2 text-sm text-slate-400">Use the locally provisioned operator credential.</p>
            </div>
            <template v-if="namedAccess">
                <label class="block text-sm">Email<input v-model="form.email" type="email" autocomplete="username" required class="mt-2 w-full border border-slate-700 bg-slate-950 px-3 py-2" /></label>
                <label class="block text-sm">Password<input v-model="form.password" type="password" autocomplete="current-password" required class="mt-2 w-full border border-slate-700 bg-slate-950 px-3 py-2" /></label>
                <p v-for="error in form.errors" :key="error" role="alert" class="text-rose-300">{{ error }}</p>
            </template>
            <label v-else class="block text-sm text-slate-300">Operator token
                <input v-model="form.token" type="password" autocomplete="off" class="mt-2 w-full border border-slate-700 bg-slate-950 px-3 py-2 text-slate-100 outline-none focus:border-cyan-400" />
            </label>
            <p v-if="form.errors.token" class="text-sm text-rose-400">{{ form.errors.token }}</p>
            <button class="w-full bg-cyan-400 px-4 py-2 font-semibold text-slate-950 disabled:opacity-50" :disabled="form.processing">Enter compiler</button>
        </form>
    </main>
</template>
