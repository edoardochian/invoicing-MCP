<script setup>
import { reactive, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { login } from '../api/auth';
import AppLogo from '../components/AppLogo.vue';
import ErrorAlert from '../components/ErrorAlert.vue';
import ThemeToggle from '../components/ThemeToggle.vue';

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
        <section class="hidden border-r border-gray-800 bg-gray-900 lg:flex lg:flex-col lg:justify-between lg:p-12">
            <div class="flex items-center gap-3">
                <AppLogo class="size-10" />
                <span class="text-lg font-semibold text-gray-50">Fatturazione</span>
            </div>

            <div class="max-w-md">
                <h1 class="text-4xl leading-tight font-semibold tracking-tight text-gray-50">Le tue fatture elettroniche, in ordine.</h1>
                <p class="mt-4 text-lg text-gray-400">
                    Crea, controlla e segui ogni documento verso lo SDI, con i calcoli IVA fatti sempre nel modo giusto.
                </p>
            </div>

            <p class="text-sm text-gray-500">FatturaPA · SDI · Laravel + Vue</p>
        </section>

        <section class="relative flex items-center justify-center px-6 py-12">
            <ThemeToggle class="absolute top-6 right-6" />

            <div class="w-full max-w-sm">
                <div class="mb-8 flex items-center gap-3 lg:hidden">
                    <AppLogo class="size-10" />
                    <span class="text-lg font-bold">Fatturazione</span>
                </div>

                <h2 class="text-2xl font-bold tracking-tight">Bentornato</h2>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Accedi con le tue credenziali per continuare.</p>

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
