<script setup>
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { logout } from '../api/auth';
import { auth } from '../stores/auth';
import AppLogo from './AppLogo.vue';
import ThemeToggle from './ThemeToggle.vue';
import UserMenu from './UserMenu.vue';

const router = useRouter();
const route = useRoute();

/** "Fatture" resta evidenziata in tutte le pagine /invoices/... (lista, dettaglio, form). */
const isInvoicesSection = computed(() => route.path.startsWith('/invoices'));
const isCustomersSection = computed(() => route.path.startsWith('/customers'));
const isLoggingOut = ref(false);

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
        <header class="sticky top-0 z-10 border-b border-gray-200 dark:border-gray-800 bg-white/80 dark:bg-gray-900/80 backdrop-blur">
            <div class="mx-auto flex h-16 max-w-6xl items-center justify-between px-4 sm:px-6">
                <div class="flex items-center gap-8">
                    <RouterLink :to="{ name: 'invoices.index' }" class="flex items-center gap-2.5">
                        <AppLogo class="size-8" />
                        <span class="text-base font-bold tracking-tight">Fatturazione</span>
                    </RouterLink>

                    <nav class="hidden items-center gap-1 sm:flex">
                        <RouterLink
                            :to="{ name: 'invoices.index' }"
                            class="rounded-lg px-3 py-2 text-sm font-medium transition hover:bg-gray-100 dark:hover:bg-gray-800 hover:text-gray-900 dark:hover:text-gray-100"
                            :class="isInvoicesSection ? 'bg-gray-100 dark:bg-gray-800 text-gray-900 dark:text-gray-100' : 'text-gray-600 dark:text-gray-400'"
                        >
                            Fatture
                        </RouterLink>
                        <RouterLink
                            :to="{ name: 'customers.index' }"
                            class="rounded-lg px-3 py-2 text-sm font-medium transition hover:bg-gray-100 dark:hover:bg-gray-800 hover:text-gray-900 dark:hover:text-gray-100"
                            :class="isCustomersSection ? 'bg-gray-100 dark:bg-gray-800 text-gray-900 dark:text-gray-100' : 'text-gray-600 dark:text-gray-400'"
                        >
                            Clienti
                        </RouterLink>
                    </nav>
                </div>

                <div class="flex items-center gap-3">
                    <div class="hidden text-right sm:block">
                        <p class="text-sm font-semibold leading-tight">{{ auth.user?.name }}</p>
                        <p class="text-xs text-gray-500 dark:text-gray-400">{{ auth.user?.email }}</p>
                    </div>
                    <ThemeToggle />
                    <UserMenu />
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
