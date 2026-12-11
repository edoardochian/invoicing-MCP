<script setup>
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { listCustomers } from '../api/customers';
import ErrorAlert from '../components/ErrorAlert.vue';
import LoadingState from '../components/LoadingState.vue';
import { auth } from '../stores/auth';

const route = useRoute();
const router = useRouter();

const customers = ref([]);
const pagination = ref(null);
const isLoading = ref(true);
const errorMessage = ref(null);

/** Ricerca e pagina vivono nell'URL (?search=rossi&page=2), come per le fatture. */
const searchTerm = computed(() => route.query.search ?? '');
const currentPage = computed(() => Number(route.query.page ?? 1));
const searchInput = ref(searchTerm.value);

async function loadCustomers() {
    isLoading.value = true;
    errorMessage.value = null;

    try {
        const response = await listCustomers({ page: currentPage.value, search: searchTerm.value });
        customers.value = response.data;
        pagination.value = response.meta;
    } catch (error) {
        errorMessage.value = error.message;
    } finally {
        isLoading.value = false;
    }
}

watch(
    () => route.query,
    () => {
        if (route.name === 'customers.index') {
            loadCustomers();
        }
    },
    { immediate: true },
);

function handleSearch() {
    router.push({ query: { ...(searchInput.value ? { search: searchInput.value } : {}) } });
}

function goToPage(page) {
    router.push({ query: { ...route.query, page } });
}

function openCustomer(customer) {
    router.push({ name: 'customers.edit', params: { id: customer.id } });
}

/** Partita IVA con prefisso paese (es. IT01234567890), altrimenti il codice fiscale. */
function fiscalIdentifier(customer) {
    return customer.vat_number ? `${customer.vat_country}${customer.vat_number}` : `CF ${customer.tax_code}`;
}
</script>

<template>
    <div class="flex flex-col gap-6">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold tracking-tight">Clienti</h1>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Le anagrafiche a cui intestare le fatture.</p>
            </div>
            <RouterLink v-if="auth.can('customers.manage')" :to="{ name: 'customers.create' }" class="btn-primary">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round">
                    <path d="M12 5v14M5 12h14" />
                </svg>
                Nuovo cliente
            </RouterLink>
        </div>

        <div class="card overflow-hidden">
            <form class="flex flex-wrap items-center gap-3 border-b border-gray-200 dark:border-gray-800 px-4 py-3 sm:px-6" @submit.prevent="handleSearch">
                <label for="customer-search" class="sr-only">Cerca</label>
                <input id="customer-search" v-model="searchInput" type="search" class="input w-auto min-w-64 flex-1" placeholder="Cerca per nome, partita IVA o codice fiscale…" />
                <button type="submit" class="btn-secondary">Cerca</button>
            </form>

            <LoadingState v-if="isLoading" />

            <div v-else-if="errorMessage" class="p-6">
                <ErrorAlert :message="errorMessage" />
            </div>

            <div v-else-if="customers.length === 0" class="flex flex-col items-center gap-3 px-6 py-20 text-center">
                <p class="font-semibold">Nessun cliente trovato</p>
                <p class="max-w-sm text-sm text-gray-500 dark:text-gray-400">
                    {{ searchTerm ? 'Prova con un altro termine di ricerca.' : 'Aggiungi il primo cliente per poter emettere fatture.' }}
                </p>
                <RouterLink v-if="!searchTerm && auth.can('customers.manage')" :to="{ name: 'customers.create' }" class="btn-primary mt-2">Aggiungi cliente</RouterLink>
            </div>

            <template v-else>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 dark:bg-gray-800/50 text-left text-xs font-semibold tracking-wide text-gray-500 dark:text-gray-400 uppercase">
                            <tr>
                                <th class="px-6 py-3">Cliente</th>
                                <th class="hidden px-6 py-3 md:table-cell">Sede</th>
                                <th class="hidden px-6 py-3 md:table-cell">Recapito SDI</th>
                                <th class="px-6 py-3 text-right">Fatture</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            <tr
                                v-for="customer in customers"
                                :key="customer.id"
                                class="cursor-pointer transition hover:bg-brand-50/40 dark:hover:bg-brand-500/10"
                                @click="openCustomer(customer)"
                            >
                                <td class="px-6 py-4">
                                    <p class="font-semibold text-gray-900 dark:text-gray-100">{{ customer.display_name }}</p>
                                    <p class="text-xs text-gray-500 dark:text-gray-400">{{ fiscalIdentifier(customer) }}</p>
                                </td>
                                <td class="hidden px-6 py-4 text-gray-600 dark:text-gray-400 md:table-cell">
                                    {{ customer.city }}<template v-if="customer.province"> ({{ customer.province }})</template>
                                </td>
                                <td class="hidden px-6 py-4 text-gray-600 dark:text-gray-400 md:table-cell">
                                    {{ customer.pec ?? customer.sdi_code ?? '—' }}
                                </td>
                                <td class="px-6 py-4 text-right tabular-nums">{{ customer.invoices_count }}</td>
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
