<script setup>
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { logout } from '../api/auth';
import { auth } from '../stores/auth';
import AppLogo from './AppLogo.vue';

const router = useRouter();
const route = useRoute();

/** "Fatture" resta evidenziata in tutte le pagine /invoices/... (lista, dettaglio, form). */
const isInvoicesSection = computed(() => route.path.startsWith('/invoices'));
const isLoggingOut = ref(false);

const userInitials = computed(() =>
    (auth.user?.name ?? '')
        .split(' ')
        .map((word) => word[0])
        .join('')
        .slice(0, 2)
        .toUpperCase(),
);

async function handleLogout() {
    isLoggingOut.value = true;

    try {
        await logout();
    } finally {
        isLoggingOut.value = false;
        router.push({ name: 'login' });
    }
}
</script>

<template>
    <div class="min-h-screen">
        <header class="sticky top-0 z-10 border-b border-slate-200 bg-white/80 backdrop-blur">
            <div class="mx-auto flex h-16 max-w-6xl items-center justify-between px-4 sm:px-6">
                <div class="flex items-center gap-8">
                    <RouterLink :to="{ name: 'invoices.index' }" class="flex items-center gap-2.5">
                        <AppLogo class="size-8" />
                        <span class="text-base font-bold tracking-tight">Fatturazione</span>
                    </RouterLink>

                    <nav class="hidden items-center gap-1 sm:flex">
                        <RouterLink
                            :to="{ name: 'invoices.index' }"
                            class="rounded-lg px-3 py-2 text-sm font-medium transition hover:bg-slate-100 hover:text-slate-900"
                            :class="isInvoicesSection ? 'bg-slate-100 text-slate-900' : 'text-slate-600'"
                        >
                            Fatture
                        </RouterLink>
                    </nav>
                </div>

                <div class="flex items-center gap-3">
                    <div class="hidden text-right sm:block">
                        <p class="text-sm font-semibold leading-tight">{{ auth.user?.name }}</p>
                        <p class="text-xs text-slate-500">{{ auth.user?.email }}</p>
                    </div>
                    <span class="grid size-9 place-items-center rounded-full bg-indigo-100 text-sm font-semibold text-indigo-700">
                        {{ userInitials }}
                    </span>
                    <button type="button" class="btn-secondary px-3" :disabled="isLoggingOut" title="Esci" @click="handleLogout">
                        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9" />
                        </svg>
                        <span class="hidden sm:inline">Esci</span>
                    </button>
                </div>
            </div>
        </header>

        <main class="mx-auto max-w-6xl px-4 py-8 sm:px-6">
            <slot />
        </main>
    </div>
</template>
