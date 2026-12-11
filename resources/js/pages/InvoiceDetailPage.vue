<script setup>
import { computed, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { changeInvoiceSdiStatus, changeInvoiceStatus, deleteInvoice, getInvoice, issueInvoice } from '../api/invoices';
import ErrorAlert from '../components/ErrorAlert.vue';
import LoadingState from '../components/LoadingState.vue';
import StatusBadge from '../components/StatusBadge.vue';
import { auth } from '../stores/auth';
import { formatDate, formatDateTime, formatMoney, formatNumber } from '../utils/format';
import { DOCUMENT_TYPES, SDI_STATUSES, STATUSES, invoiceTitle, statusChangeLabel, vatSummary } from '../utils/invoice';

const props = defineProps({
    id: { type: String, required: true },
});

const router = useRouter();

const invoice = ref(null);
const isLoading = ref(true);
const errorMessage = ref(null);
const actionErrorMessage = ref(null);
const isDeleting = ref(false);
const isIssuing = ref(false);
const isChangingStatus = ref(false);
const transition = ref({ status: '', sdiStatus: '', reason: '' });

const isDraft = computed(() => invoice.value?.status === 'draft');

/**
 * Stati raggiungibili secondo la macchina a stati, ma solo se il ruolo consente il cambio:
 * senza permesso la lista è vuota e il riquadro "Cambia stato" non compare.
 */
const allowedStatuses = computed(() => (auth.can('invoices.change-status') ? (invoice.value?.allowed_statuses ?? []) : []));
const allowedSdiStatuses = computed(() => (auth.can('invoices.change-sdi-status') ? (invoice.value?.allowed_sdi_statuses ?? []) : []));
const vatRows = computed(() => (invoice.value ? vatSummary(invoice.value.details).rows : []));

/** Storico dal più recente: in una timeline si legge dall'alto l'ultimo evento. */
const timeline = computed(() => [...(invoice.value?.status_history ?? [])].reverse());

onMounted(async () => {
    try {
        invoice.value = await getInvoice(props.id);
    } catch (error) {
        errorMessage.value = error.status === 404 ? 'Fattura non trovata.' : error.message;
    } finally {
        isLoading.value = false;
    }
});

async function handleDelete() {
    if (!window.confirm(`Eliminare definitivamente ${invoiceTitle(invoice.value)}?`)) {
        return;
    }

    isDeleting.value = true;
    actionErrorMessage.value = null;

    try {
        await deleteInvoice(invoice.value.id);
        router.push({ name: 'invoices.index' });
    } catch (error) {
        actionErrorMessage.value = error.message;
    } finally {
        isDeleting.value = false;
    }
}

/**
 * Cambia lo stato su uno dei due assi. Le opzioni nei menu arrivano dal server
 * (allowed_statuses, allowed_sdi_statuses): il frontend non conosce la macchina a stati.
 */
async function handleTransition(field) {
    isChangingStatus.value = true;
    actionErrorMessage.value = null;

    try {
        const reason = transition.value.reason || null;

        invoice.value = field === 'sdi_status'
            ? await changeInvoiceSdiStatus(invoice.value.id, transition.value.sdiStatus, reason)
            : await changeInvoiceStatus(invoice.value.id, transition.value.status, reason);

        transition.value = { status: '', sdiStatus: '', reason: '' };
    } catch (error) {
        actionErrorMessage.value = error.fieldError?.(field) ?? error.message;
    } finally {
        isChangingStatus.value = false;
    }
}

/**
 * Emette la bozza: il server assegna numero, anno e data di emissione.
 * La risposta è la fattura aggiornata, quindi la pagina si aggiorna senza ricaricare.
 */
async function handleIssue() {
    if (!window.confirm(`Emettere ${invoiceTitle(invoice.value)}? Dopo l'emissione non potrà più essere modificata né eliminata.`)) {
        return;
    }

    isIssuing.value = true;
    actionErrorMessage.value = null;

    try {
        invoice.value = await issueInvoice(invoice.value.id);
    } catch (error) {
        actionErrorMessage.value = error.message;
    } finally {
        isIssuing.value = false;
    }
}
</script>

<template>
    <LoadingState v-if="isLoading" />

    <div v-else-if="errorMessage" class="flex flex-col gap-4">
        <ErrorAlert :message="errorMessage" />
        <RouterLink :to="{ name: 'invoices.index' }" class="btn-secondary self-start">Torna alle fatture</RouterLink>
    </div>

    <div v-else class="flex flex-col gap-6">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <RouterLink :to="{ name: 'invoices.index' }" class="text-sm font-medium text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-200">← Fatture</RouterLink>
                <div class="mt-2 flex flex-wrap items-center gap-3">
                    <h1 class="text-2xl font-bold tracking-tight">{{ invoiceTitle(invoice) }}</h1>
                    <StatusBadge :status="invoice.status" />
                    <StatusBadge v-if="invoice.sdi_status" :status="invoice.sdi_status" field="sdi_status" />
                </div>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Creata il {{ formatDateTime(invoice.created_at) }}</p>
            </div>

            <div v-if="isDraft" class="flex gap-2">
                <template v-if="auth.can('invoices.manage')">
                    <button type="button" class="btn-danger" :disabled="isDeleting || isIssuing" @click="handleDelete">
                        {{ isDeleting ? 'Eliminazione…' : 'Elimina' }}
                    </button>
                    <RouterLink :to="{ name: 'invoices.edit', params: { id: invoice.id } }" class="btn-secondary">Modifica</RouterLink>
                </template>
                <button v-if="auth.can('invoices.issue')" type="button" class="btn-primary" :disabled="isDeleting || isIssuing" @click="handleIssue">
                    {{ isIssuing ? 'Emissione…' : 'Emetti' }}
                </button>
            </div>
        </div>

        <ErrorAlert :message="actionErrorMessage" />

        <div class="grid items-start gap-6 lg:grid-cols-3">
            <div class="flex flex-col gap-6 lg:col-span-2">
                <section class="card grid gap-6 p-6 sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <p class="text-xs font-medium tracking-wide text-gray-500 dark:text-gray-400 uppercase">Tipo</p>
                        <p class="mt-1 text-sm font-semibold">{{ DOCUMENT_TYPES[invoice.document_type] ?? invoice.document_type }}</p>
                        <p class="text-xs text-gray-500 dark:text-gray-400">{{ invoice.document_type }}</p>
                    </div>
                    <div>
                        <p class="text-xs font-medium tracking-wide text-gray-500 dark:text-gray-400 uppercase">Data emissione</p>
                        <p class="mt-1 text-sm font-semibold">{{ invoice.issue_date ? formatDate(invoice.issue_date) : 'Non emessa' }}</p>
                    </div>
                    <div>
                        <p class="text-xs font-medium tracking-wide text-gray-500 dark:text-gray-400 uppercase">Scadenza</p>
                        <p class="mt-1 text-sm font-semibold">{{ formatDate(invoice.due_date) }}</p>
                    </div>
                    <div>
                        <p class="text-xs font-medium tracking-wide text-gray-500 dark:text-gray-400 uppercase">ID SDI</p>
                        <p class="mt-1 truncate text-sm font-semibold">{{ invoice.sdi_identifier ?? '—' }}</p>
                    </div>
                </section>

                <section class="card p-6">
                    <h2 class="text-base font-semibold">Cliente</h2>
                    <div v-if="invoice.customer" class="mt-3 text-sm">
                        <RouterLink :to="{ name: 'customers.edit', params: { id: invoice.customer.id } }" class="font-semibold hover:underline">
                            {{ invoice.customer.display_name }}
                        </RouterLink>
                        <p class="text-gray-600 dark:text-gray-400">
                            {{ invoice.customer.address }} {{ invoice.customer.street_number }}, {{ invoice.customer.postal_code }} {{ invoice.customer.city }}
                            <template v-if="invoice.customer.province">({{ invoice.customer.province }})</template>
                        </p>
                        <p class="text-gray-600 dark:text-gray-400">
                            <template v-if="invoice.customer.vat_number">P.IVA {{ invoice.customer.vat_country }}{{ invoice.customer.vat_number }}</template>
                            <template v-if="invoice.customer.vat_number && invoice.customer.tax_code"> · </template>
                            <template v-if="invoice.customer.tax_code">CF {{ invoice.customer.tax_code }}</template>
                        </p>
                    </div>
                    <p v-else class="mt-3 text-sm text-gray-500 dark:text-gray-400">Nessun cliente: modifica la bozza e indicane uno prima di emetterla.</p>
                </section>

                <section class="card overflow-hidden">
                    <h2 class="px-6 pt-5 pb-3 text-base font-semibold">Righe</h2>
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead class="bg-gray-50 dark:bg-gray-800/50 text-left text-xs font-semibold tracking-wide text-gray-500 dark:text-gray-400 uppercase">
                                <tr>
                                    <th class="px-6 py-3">#</th>
                                    <th class="px-6 py-3">Descrizione</th>
                                    <th class="px-6 py-3 text-right">Q.tà</th>
                                    <th class="hidden px-6 py-3 text-right sm:table-cell">Prezzo</th>
                                    <th class="px-6 py-3 text-right">IVA</th>
                                    <th class="px-6 py-3 text-right">Totale</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                <tr v-for="detail in invoice.details" :key="detail.id">
                                    <td class="px-6 py-4 text-gray-400 dark:text-gray-500">{{ detail.line_number }}</td>
                                    <td class="px-6 py-4">
                                        <p class="font-medium">{{ detail.description }}</p>
                                        <p v-if="detail.discount_percentage" class="text-xs text-emerald-600 dark:text-emerald-400">Sconto {{ formatNumber(detail.discount_percentage, 2) }}%</p>
                                    </td>
                                    <td class="px-6 py-4 text-right whitespace-nowrap tabular-nums">
                                        {{ formatNumber(detail.quantity) }} <span class="text-gray-400 dark:text-gray-500">{{ detail.unit_of_measure }}</span>
                                    </td>
                                    <td class="hidden px-6 py-4 text-right tabular-nums sm:table-cell">{{ formatMoney(detail.unit_price, invoice.currency) }}</td>
                                    <td class="px-6 py-4 text-right whitespace-nowrap">
                                        {{ formatNumber(detail.vat_rate, 2) }}%
                                        <span v-if="detail.vat_nature" class="block text-xs text-gray-400 dark:text-gray-500">{{ detail.vat_nature }}</span>
                                    </td>
                                    <td class="px-6 py-4 text-right font-semibold tabular-nums">{{ formatMoney(detail.total_price, invoice.currency) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section v-if="invoice.notes" class="card p-6">
                    <h2 class="text-base font-semibold">Note</h2>
                    <p class="mt-2 text-sm whitespace-pre-line text-gray-600 dark:text-gray-400">{{ invoice.notes }}</p>
                </section>
            </div>

            <div class="flex flex-col gap-6">
                <section class="card p-6">
                    <h2 class="text-base font-semibold">Totali</h2>
                    <dl class="mt-4 flex flex-col gap-2 text-sm">
                        <div v-for="row in vatRows" :key="row.rate" class="flex justify-between text-gray-600 dark:text-gray-400">
                            <dt>IVA {{ row.rate }}% su {{ formatMoney(row.taxable, invoice.currency) }}</dt>
                            <dd class="tabular-nums">{{ formatMoney(row.vat, invoice.currency) }}</dd>
                        </div>
                        <div class="mt-2 flex justify-between border-t border-gray-200 dark:border-gray-800 pt-3">
                            <dt class="text-gray-600 dark:text-gray-400">Imponibile</dt>
                            <dd class="font-medium tabular-nums">{{ formatMoney(invoice.taxable_amount, invoice.currency) }}</dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-gray-600 dark:text-gray-400">IVA</dt>
                            <dd class="font-medium tabular-nums">{{ formatMoney(invoice.vat_amount, invoice.currency) }}</dd>
                        </div>
                        <div class="mt-2 flex items-baseline justify-between border-t border-gray-200 dark:border-gray-800 pt-3">
                            <dt class="font-semibold">Totale documento</dt>
                            <dd class="text-2xl font-bold tracking-tight tabular-nums">{{ formatMoney(invoice.total_amount, invoice.currency) }}</dd>
                        </div>
                    </dl>
                </section>

                <section v-if="allowedStatuses.length || allowedSdiStatuses.length" class="card flex flex-col gap-4 p-6">
                    <h2 class="text-base font-semibold">Cambia stato</h2>

                    <div v-if="allowedStatuses.length" class="flex flex-col gap-1.5">
                        <label for="next-status" class="label">Stato</label>
                        <div class="flex gap-2">
                            <select id="next-status" v-model="transition.status" class="input">
                                <option value="" disabled>Scegli…</option>
                                <option v-for="status in allowedStatuses" :key="status" :value="status">{{ STATUSES[status]?.label ?? status }}</option>
                            </select>
                            <button type="button" class="btn-primary shrink-0" :disabled="!transition.status || isChangingStatus" @click="handleTransition('status')">Applica</button>
                        </div>
                    </div>

                    <div v-if="allowedSdiStatuses.length" class="flex flex-col gap-1.5">
                        <label for="next-sdi-status" class="label">Esito SDI <span class="font-normal text-gray-400 dark:text-gray-500">(simulato)</span></label>
                        <div class="flex gap-2">
                            <select id="next-sdi-status" v-model="transition.sdiStatus" class="input">
                                <option value="" disabled>Scegli…</option>
                                <option v-for="status in allowedSdiStatuses" :key="status" :value="status">{{ SDI_STATUSES[status]?.label ?? status }}</option>
                            </select>
                            <button type="button" class="btn-primary shrink-0" :disabled="!transition.sdiStatus || isChangingStatus" @click="handleTransition('sdi_status')">Applica</button>
                        </div>
                    </div>

                    <div class="flex flex-col gap-1.5">
                        <label for="transition-reason" class="label">Motivazione <span class="font-normal text-gray-400 dark:text-gray-500">(facoltativa)</span></label>
                        <input id="transition-reason" v-model="transition.reason" type="text" class="input" maxlength="1000" />
                    </div>
                </section>

                <section class="card p-6">
                    <h2 class="text-base font-semibold">Storico stati</h2>
                    <ol class="mt-4 flex flex-col">
                        <li v-for="(change, index) in timeline" :key="change.id" class="relative flex gap-3 pb-5 last:pb-0">
                            <span v-if="index < timeline.length - 1" class="absolute top-4 left-[7px] h-full w-px bg-gray-200 dark:bg-gray-800" />
                            <span class="relative mt-1 size-[15px] shrink-0 rounded-full border-4 border-white dark:border-gray-900 bg-brand-500 ring-1 ring-brand-200 dark:ring-brand-500/40" />
                            <div class="text-sm">
                                <p class="font-medium">
                                    <span v-if="change.field === 'sdi_status'" class="mr-1 rounded bg-violet-50 dark:bg-violet-500/10 px-1.5 py-0.5 text-[10px] font-semibold text-violet-700 dark:text-violet-300">SDI</span>
                                    <template v-if="change.from_status">{{ statusChangeLabel(change.field, change.from_status) }} → </template>
                                    {{ statusChangeLabel(change.field, change.to_status) }}
                                </p>
                                <p class="text-xs text-gray-500 dark:text-gray-400">
                                    {{ formatDateTime(change.created_at) }} · {{ change.changed_by?.name ?? 'Sistema' }}
                                </p>
                                <p v-if="change.reason" class="mt-1 text-xs text-gray-600 dark:text-gray-400">{{ change.reason }}</p>
                            </div>
                        </li>
                        <li v-if="timeline.length === 0" class="text-sm text-gray-500 dark:text-gray-400">Nessun cambio di stato registrato.</li>
                    </ol>
                </section>
            </div>
        </div>
    </div>
</template>
