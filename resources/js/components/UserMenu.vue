<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { fetchCurrentUser } from '../api/auth';
import { auth } from '../stores/auth';
import { formatDateTime } from '../utils/format';
import ErrorAlert from './ErrorAlert.vue';

const isOpen = ref(false);
const isLoading = ref(false);
const errorMessage = ref(null);
const menuElement = ref(null);

const userInitials = computed(() =>
    (auth.user?.name ?? '')
        .split(' ')
        .map((word) => word[0])
        .join('')
        .slice(0, 2)
        .toUpperCase(),
);

/**
 * Apre il pannello e ricarica i dati da GET /api/v1/me,
 * così mostra sempre le informazioni aggiornate dal server.
 */
async function toggleMenu() {
    isOpen.value = !isOpen.value;

    if (!isOpen.value) {
        return;
    }

    isLoading.value = true;
    errorMessage.value = null;

    try {
        await fetchCurrentUser();
    } catch (error) {
        errorMessage.value = error.message;
    } finally {
        isLoading.value = false;
    }
}

function closeMenu() {
    isOpen.value = false;
}

/** Chiude il pannello cliccando fuori. */
function handleDocumentClick(event) {
    if (isOpen.value && !menuElement.value?.contains(event.target)) {
        closeMenu();
    }
}

/** Chiude il pannello con il tasto Esc. */
function handleKeydown(event) {
    if (event.key === 'Escape') {
        closeMenu();
    }
}

onMounted(() => {
    document.addEventListener('click', handleDocumentClick);
    document.addEventListener('keydown', handleKeydown);
});

onBeforeUnmount(() => {
    document.removeEventListener('click', handleDocumentClick);
    document.removeEventListener('keydown', handleKeydown);
});
</script>

<template>
    <div ref="menuElement" class="relative">
        <button
            type="button"
            class="grid size-9 place-items-center rounded-full bg-brand-100 dark:bg-brand-500/20 text-sm font-semibold text-brand-700 dark:text-brand-300 transition hover:bg-brand-200 dark:hover:bg-brand-500/30 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600"
            :class="{ 'ring-2 ring-brand-500 ring-offset-2 dark:ring-offset-gray-900': isOpen }"
            title="Il tuo profilo"
            aria-haspopup="dialog"
            :aria-expanded="isOpen"
            @click="toggleMenu"
        >
            {{ userInitials }}
        </button>

        <div v-if="isOpen" class="card absolute right-0 mt-2 w-72 p-4" role="dialog" aria-label="Informazioni utente">
            <div class="flex items-center gap-3 border-b border-gray-100 dark:border-gray-800 pb-3">
                <span class="grid size-11 shrink-0 place-items-center rounded-full bg-brand-100 dark:bg-brand-500/20 text-base font-semibold text-brand-700 dark:text-brand-300">
                    {{ userInitials }}
                </span>
                <div class="min-w-0">
                    <p class="truncate text-sm font-semibold">{{ auth.user?.name }}</p>
                    <p class="truncate text-xs text-gray-500 dark:text-gray-400">{{ auth.user?.email }}</p>
                </div>
            </div>

            <div v-if="isLoading" class="flex items-center gap-2 pt-3 text-sm text-gray-500 dark:text-gray-400">
                <svg class="size-4 animate-spin text-brand-600 dark:text-brand-400" viewBox="0 0 24 24" fill="none">
                    <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" class="opacity-20" />
                    <path d="M22 12a10 10 0 0 0-10-10" stroke="currentColor" stroke-width="3" stroke-linecap="round" />
                </svg>
                Caricamento…
            </div>

            <div v-else-if="errorMessage" class="pt-3">
                <ErrorAlert :message="errorMessage" />
            </div>

            <dl v-else class="space-y-2 pt-3 text-sm">
                <div class="flex justify-between gap-4">
                    <dt class="text-gray-500 dark:text-gray-400">ID utente</dt>
                    <dd class="font-medium">#{{ auth.user?.id }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-gray-500 dark:text-gray-400">Ruolo</dt>
                    <dd class="font-medium">{{ auth.user?.role_label }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-gray-500 dark:text-gray-400">Email</dt>
                    <dd class="truncate font-medium">{{ auth.user?.email }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-gray-500 dark:text-gray-400">Verifica email</dt>
                    <dd v-if="auth.user?.email_verified_at" class="text-right font-medium text-emerald-600 dark:text-emerald-400">
                        Verificata
                        <span class="block text-xs font-normal text-gray-500 dark:text-gray-400">{{ formatDateTime(auth.user.email_verified_at) }}</span>
                    </dd>
                    <dd v-else class="font-medium text-amber-600 dark:text-amber-400">Non verificata</dd>
                </div>
            </dl>
        </div>
    </div>
</template>
