<script setup>
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { listInvoices } from '../api/invoices';
import ErrorAlert from '../components/ErrorAlert.vue';
import LoadingState from '../components/LoadingState.vue';
import StatusBadge from '../components/StatusBadge.vue';
import { auth } from '../stores/auth';
import { formatDate, formatMoney } from '../utils/format';
import { DOCUMENT_TYPES, STATUSES, invoiceTitle } from '../utils/invoice';

const route = useRoute();
const router = useRouter();

const invoices = ref([]);
const pagination = ref(null);
const isLoading = ref(true);
const errorMessage = ref(null);

/**
 * Filtro e pagina vivono nell'URL (?status=draft&page=2): così si possono
 * condividere, e il tasto "indietro" del browser funziona come ci si aspetta.
 */
const statusFilter = computed(() => route.query.status ?? '');
const currentPage = computed(() => Number(route.query.page ?? 1));

async function loadInvoices() {
    isLoading.value = true;
    errorMessage.value = null;

    try {
        const response = await listInvoices({ page: currentPage.value, status: statusFilter.value });
        invoices.value = response.data;
        pagination.value = response.meta;
    } catch (error) {
        errorMessage.value = error.message;
    } finally {
        isLoading.value = false;
    }
}

/** Ricarica ogni volta che cambiano i parametri dell'URL (e subito, al primo ingresso). */
watch(
    () => route.query,
    () => {
        if (route.name === 'invoices.index') {
            loadInvoices();
        }
    },
    { immediate: true },
);

function changeFilter(status) {
    router.push({ query: { ...(status ? { status } : {}) } });
}

function goToPage(page) {
    router.push({ query: { ...route.query, page } });
}

function openInvoice(invoice) {
    router.push({ name: 'invoices.show', params: { id: invoice.id } });
}
</script>

<template>
    <div class="flex flex-col gap-6">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold tracking-tight">Fatture</h1>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Tutti i documenti emessi e in bozza.</p>
            </div>
            <RouterLink v-if="auth.can('invoices.manage')" :to="{ name: 'invoices.create' }" class="btn-primary">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round">
                    <path d="M12 5v14M5 12h14" />
                </svg>
                Nuova fattura
            </RouterLink>
        </div>

        <div class="card overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 dark:border-gray-800 px-4 py-3 sm:px-6">
                <label for="status-filter" class="text-sm font-medium text-gray-600 dark:text-gray-400">Stato</label>
                <select id="status-filter" class="input w-auto min-w-48" :value="statusFilter" @change="changeFilter($event.target.value)">
                    <option value="">Tutti gli stati</option>
                    <option v-for="(status, key) in STATUSES" :key="key" :value="key">{{ status.label }}</option>
                </select>
            </div>

            <LoadingState v-if="isLoading" />

            <div v-else-if="errorMessage" class="p-6">
                <ErrorAlert :message="errorMessage" />
            </div>

            <div v-else-if="invoices.length === 0" class="flex flex-col items-center gap-3 px-6 py-20 text-center">
                <span class="grid size-12 place-items-center rounded-full bg-brand-50 dark:bg-brand-500/10 text-brand-600 dark:text-brand-400">
                    <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
                        <path d="M14 2v6h6M12 18v-6M9 15h6" />
                    </svg>
                </span>
                <p class="font-semibold">Nessuna fattura trovata</p>
                <p class="max-w-sm text-sm text-gray-500 dark:text-gray-400">
                    {{ statusFilter ? 'Nessun documento con questo stato.' : 'Crea la tua prima fattura per iniziare.' }}
                </p>
                <RouterLink v-if="!statusFilter && auth.can('invoices.manage')" :to="{ name: 'invoices.create' }" class="btn-primary mt-2">Crea fattura</RouterLink>
            </div>

            <template v-else>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 dark:bg-gray-800/50 text-left text-xs font-semibold tracking-wide text-gray-500 dark:text-gray-400 uppercase">
                            <tr>
                                <th class="px-6 py-3">Documento</th>
                                <th class="hidden px-6 py-3 sm:table-cell">Cliente</th>
                                <th class="hidden px-6 py-3 md:table-cell">Data</th>
                                <th class="hidden px-6 py-3 md:table-cell">Scadenza</th>
                                <th class="px-6 py-3">Stato</th>
                                <th class="px-6 py-3 text-right">Totale</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            <tr
                                v-for="invoice in invoices"
                                :key="invoice.id"
                                class="cursor-pointer transition hover:bg-brand-50/40 dark:hover:bg-brand-500/10"
                                @click="openInvoice(invoice)"
                            >
                                <td class="px-6 py-4">
                                    <p class="font-semibold text-gray-900 dark:text-gray-100">{{ invoiceTitle(invoice) }}</p>
                                    <p class="text-xs text-gray-500 dark:text-gray-400">{{ invoice.document_type }} · {{ DOCUMENT_TYPES[invoice.document_type] }}</p>
                                </td>
                                <td class="hidden px-6 py-4 text-gray-600 dark:text-gray-400 sm:table-cell">{{ invoice.customer?.display_name ?? '—' }}</td>
                                <td class="hidden px-6 py-4 text-gray-600 dark:text-gray-400 md:table-cell">{{ formatDate(invoice.issue_date) }}</td>
                                <td class="hidden px-6 py-4 text-gray-600 dark:text-gray-400 md:table-cell">{{ formatDate(invoice.due_date) }}</td>
                                <td class="px-6 py-4"><StatusBadge :status="invoice.status" /></td>
                                <td class="px-6 py-4 text-right font-semibold tabular-nums">{{ formatMoney(invoice.total_amount, invoice.currency) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div v-if="pagination" class="flex items-center justify-between border-t border-gray-200 dark:border-gray-800 px-6 py-3 text-sm text-gray-600 dark:text-gray-400">
                    <p>
                        <span class="font-medium text-gray-900 dark:text-gray-100">{{ pagination.from }}–{{ pagination.to }}</span>
                        di <span class="font-medium text-gray-900 dark:text-gray-100">{{ pagination.total }}</span>
                    </p>
                    <div class="flex gap-2">
                        <button type="button" class="btn-secondary px-3 py-1.5" :disabled="pagination.current_page <= 1" @click="goToPage(pagination.current_page - 1)">
                            Precedente
                        </button>
                        <button
                            type="button"
                            class="btn-secondary px-3 py-1.5"
                            :disabled="pagination.current_page >= pagination.last_page"
                            @click="goToPage(pagination.current_page + 1)"
                        >
                            Successiva
                        </button>
                    </div>
                </div>
            </template>
        </div>
    </div>
</template>
