<script setup>
import { reactive, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { login } from '../api/auth';
import AppLogo from '../components/AppLogo.vue';
import ErrorAlert from '../components/ErrorAlert.vue';

const router = useRouter();
const route = useRoute();

/** I campi del form: `v-model` li tiene sincronizzati con gli input. */
const form = reactive({ email: '', password: '' });
const errorMessage = ref(null);
const isSubmitting = ref(false);

async function handleSubmit() {
    errorMessage.value = null;
    isSubmitting.value = true;

    try {
        await login(form.email, form.password);
        router.push(route.query.redirect || { name: 'invoices.index' });
    } catch (error) {
        errorMessage.value =
            error.status === 429 ? 'Troppi tentativi di accesso. Riprova tra un minuto.' : (error.fieldError?.('email') ?? error.message);
    } finally {
        isSubmitting.value = false;
    }
}
</script>

<template>
    <div class="grid min-h-screen lg:grid-cols-2">
        <section class="relative hidden overflow-hidden bg-indigo-700 lg:flex lg:flex-col lg:justify-between lg:p-12">
            <div class="absolute -top-24 -right-24 size-96 rounded-full bg-indigo-500/40 blur-3xl" />
            <div class="absolute -bottom-32 -left-20 size-96 rounded-full bg-violet-500/30 blur-3xl" />

            <div class="relative flex items-center gap-3">
                <AppLogo class="size-10 [&_rect]:fill-white/15" />
                <span class="text-lg font-bold text-white">Fatturazione</span>
            </div>

            <div class="relative max-w-md">
                <h1 class="text-4xl leading-tight font-bold text-white">Le tue fatture elettroniche, in ordine.</h1>
                <p class="mt-4 text-lg text-indigo-100">
                    Crea, controlla e segui ogni documento verso lo SDI, con i calcoli IVA fatti sempre nel modo giusto.
                </p>
            </div>

            <p class="relative text-sm text-indigo-200">FatturaPA · SDI · Laravel + Vue</p>
        </section>

        <section class="flex items-center justify-center px-6 py-12">
            <div class="w-full max-w-sm">
                <div class="mb-8 flex items-center gap-3 lg:hidden">
                    <AppLogo class="size-10" />
                    <span class="text-lg font-bold">Fatturazione</span>
                </div>

                <h2 class="text-2xl font-bold tracking-tight">Bentornato</h2>
                <p class="mt-1 text-sm text-slate-500">Accedi con le tue credenziali per continuare.</p>

                <form class="mt-8 flex flex-col gap-5" @submit.prevent="handleSubmit">
                    <ErrorAlert :message="errorMessage" />

                    <div>
                        <label for="email" class="label">Email</label>
                        <input id="email" v-model="form.email" type="email" autocomplete="email" required class="input" placeholder="nome@azienda.it" />
                    </div>

                    <div>
                        <label for="password" class="label">Password</label>
                        <input id="password" v-model="form.password" type="password" autocomplete="current-password" required class="input" />
                    </div>

                    <button type="submit" class="btn-primary w-full py-2.5" :disabled="isSubmitting">
                        {{ isSubmitting ? 'Accesso in corso…' : 'Accedi' }}
                    </button>
                </form>
            </div>
        </section>
    </div>
</template>
