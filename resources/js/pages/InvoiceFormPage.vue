<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { useRouter } from 'vue-router';
import { listCustomers } from '../api/customers';
import { createInvoice, getInvoice, updateInvoice } from '../api/invoices';
import ErrorAlert from '../components/ErrorAlert.vue';
import LoadingState from '../components/LoadingState.vue';
import { auth } from '../stores/auth';
import { formatMoney } from '../utils/format';
import { DOCUMENT_TYPES, VAT_NATURES, VAT_RATES, invoiceTitle, lineTotal, vatSummary } from '../utils/invoice';

/** `id` arriva dall'URL /invoices/:id/edit; in /invoices/new non c'è e siamo in creazione. */
const props = defineProps({
    id: { type: String, default: null },
});

const router = useRouter();
const isEditing = computed(() => props.id !== null);

let nextLineKey = 0;

function emptyLine() {
    return { key: nextLineKey++, description: '', quantity: 1, unit_of_measure: '', unit_price: '', discount_percentage: '', vat_rate: 22, vat_nature: '' };
}

const form = reactive({
    customer_id: '',
    document_type: 'TD01',
    due_date: '',
    notes: '',
    details: [emptyLine()],
});

/** Clienti tra cui scegliere: per ora i primi 100 in ordine alfabetico. */
const customers = ref([]);
const loadedInvoice = ref(null);
const isLoading = ref(isEditing.value);
const loadErrorMessage = ref(null);
const isSubmitting = ref(false);
const submitError = ref(null);

/** Anteprima dei totali, ricalcolata a ogni tasto premuto grazie a `computed`. */
const summary = computed(() => vatSummary(form.details));

/** Una fattura non in bozza non si può modificare (lo impone la InvoicePolicy sul server). */
const isLocked = computed(() => loadedInvoice.value !== null && loadedInvoice.value.status !== 'draft');

const submitErrorMessage = computed(() => {
    if (!submitError.value) {
        return null;
    }

    return submitError.value.status === 422 ? 'Alcuni campi non sono validi: controlla quelli evidenziati.' : submitError.value.message;
});

function fieldError(field) {
    return submitError.value?.fieldError?.(field) ?? null;
}

onMounted(async () => {
    listCustomers({ perPage: 100 })
        .then((response) => {
            customers.value = response.data;
        })
        .catch(() => {});

    if (!isEditing.value) {
        return;
    }

    try {
        const invoice = await getInvoice(props.id);
        loadedInvoice.value = invoice;

        form.customer_id = invoice.customer_id ?? '';
        form.document_type = invoice.document_type;
        form.due_date = invoice.due_date ?? '';
        form.notes = invoice.notes ?? '';
        form.details = invoice.details.map((detail) => ({
            key: nextLineKey++,
            description: detail.description,
            quantity: Number(detail.quantity),
            unit_of_measure: detail.unit_of_measure ?? '',
            unit_price: Number(detail.unit_price),
            discount_percentage: detail.discount_percentage === null ? '' : Number(detail.discount_percentage),
            vat_rate: Number(detail.vat_rate),
            vat_nature: detail.vat_nature ?? '',
        }));
    } catch (error) {
        loadErrorMessage.value = error.status === 404 ? 'Fattura non trovata.' : error.message;
    } finally {
        isLoading.value = false;
    }
});

function addLine() {
    form.details.push(emptyLine());
}

function removeLine(index) {
    form.details.splice(index, 1);
}

function handleVatRateChange(line) {
    if (Number(line.vat_rate) !== 0) {
        line.vat_nature = '';
    }
}

/**
 * Trasforma lo stato del form nel JSON che il backend si aspetta.
 * Non inviamo totali né numeri di riga: li calcola il server.
 */
function buildPayload() {
    return {
        customer_id: form.customer_id || null,
        document_type: form.document_type,
        due_date: form.due_date || null,
        notes: form.notes || null,
        details: form.details.map((line) => ({
            description: line.description,
            quantity: line.quantity,
            unit_of_measure: line.unit_of_measure || null,
            unit_price: line.unit_price,
            discount_percentage: line.discount_percentage === '' ? null : line.discount_percentage,
            vat_rate: line.vat_rate,
            vat_nature: Number(line.vat_rate) === 0 ? line.vat_nature || null : null,
        })),
    };
}

async function handleSubmit() {
    submitError.value = null;
    isSubmitting.value = true;

    try {
        const invoice = isEditing.value ? await updateInvoice(props.id, buildPayload()) : await createInvoice(buildPayload());
        router.push({ name: 'invoices.show', params: { id: invoice.id } });
    } catch (error) {
        submitError.value = error;
        window.scrollTo({ top: 0, behavior: 'smooth' });
    } finally {
        isSubmitting.value = false;
    }
}

const cancelRoute = computed(() => (isEditing.value ? { name: 'invoices.show', params: { id: props.id } } : { name: 'invoices.index' }));
</script>

<template>
    <LoadingState v-if="isLoading" />

    <div v-else-if="loadErrorMessage" class="flex flex-col gap-4">
        <ErrorAlert :message="loadErrorMessage" />
        <RouterLink :to="{ name: 'invoices.index' }" class="btn-secondary self-start">Torna alle fatture</RouterLink>
    </div>

    <div v-else-if="isLocked" class="card flex flex-col items-start gap-3 p-6">
        <h1 class="text-lg font-semibold">{{ invoiceTitle(loadedInvoice) }} non è modificabile</h1>
        <p class="text-sm text-gray-600 dark:text-gray-400">Solo le fatture in bozza si possono modificare. Per correggere una fattura emessa si emette una nota di credito.</p>
        <RouterLink :to="cancelRoute" class="btn-secondary">Torna alla fattura</RouterLink>
    </div>

    <form v-else class="flex flex-col gap-6" @submit.prevent="handleSubmit">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <RouterLink :to="cancelRoute" class="text-sm font-medium text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-200">← Indietro</RouterLink>
                <h1 class="mt-2 text-2xl font-bold tracking-tight">
                    {{ isEditing ? `Modifica ${invoiceTitle(loadedInvoice)}` : 'Nuova fattura' }}
                </h1>
            </div>
        </div>

        <ErrorAlert :message="submitErrorMessage" />

        <div class="grid items-start gap-6 lg:grid-cols-3">
            <div class="flex flex-col gap-6 lg:col-span-2">
                <section class="card p-6">
                    <h2 class="text-base font-semibold">Dati generali</h2>
                    <div class="mt-5 grid gap-5 sm:grid-cols-2">
                        <div class="sm:col-span-2">
                            <div class="flex items-baseline justify-between">
                                <label for="customer_id" class="label">Cliente</label>
                                <RouterLink v-if="auth.can('customers.manage')" :to="{ name: 'customers.create' }" class="text-xs font-medium text-brand-600 dark:text-brand-400 hover:underline">+ Nuovo cliente</RouterLink>
                            </div>
                            <select id="customer_id" v-model="form.customer_id" required class="input" :class="{ 'input-error': fieldError('customer_id') }">
                                <option value="" disabled>Seleziona il cliente…</option>
                                <option v-for="customer in customers" :key="customer.id" :value="customer.id">
                                    {{ customer.display_name }} – {{ customer.vat_number ? customer.vat_country + customer.vat_number : customer.tax_code }}
                                </option>
                            </select>
                            <p v-if="fieldError('customer_id')" class="mt-1 text-xs text-red-600 dark:text-red-400">{{ fieldError('customer_id') }}</p>
                        </div>

                        <div>
                            <label for="document_type" class="label">Tipo documento</label>
                            <select id="document_type" v-model="form.document_type" class="input" :class="{ 'input-error': fieldError('document_type') }">
                                <option v-for="(label, code) in DOCUMENT_TYPES" :key="code" :value="code">{{ code }} – {{ label }}</option>
                            </select>
                            <p v-if="fieldError('document_type')" class="mt-1 text-xs text-red-600 dark:text-red-400">{{ fieldError('document_type') }}</p>
                        </div>

                        <div>
                            <label for="due_date" class="label">Scadenza pagamento</label>
                            <input id="due_date" v-model="form.due_date" type="date" class="input" :class="{ 'input-error': fieldError('due_date') }" />
                            <p v-if="fieldError('due_date')" class="mt-1 text-xs text-red-600 dark:text-red-400">{{ fieldError('due_date') }}</p>
                        </div>

                        <div class="sm:col-span-2">
                            <label for="notes" class="label">Note <span class="font-normal text-gray-400 dark:text-gray-500">(facoltative)</span></label>
                            <textarea id="notes" v-model="form.notes" rows="2" class="input" maxlength="2000" placeholder="Es. riferimento ordine, causale…" />
                        </div>
                    </div>
                </section>

                <section class="card p-6">
                    <div class="flex items-center justify-between">
                        <h2 class="text-base font-semibold">Righe</h2>
                        <span class="text-sm text-gray-500 dark:text-gray-400">{{ form.details.length }} {{ form.details.length === 1 ? 'riga' : 'righe' }}</span>
                    </div>
                    <p v-if="fieldError('details')" class="mt-2 text-sm text-red-600 dark:text-red-400">{{ fieldError('details') }}</p>

                    <div class="mt-5 flex flex-col gap-4">
                        <div v-for="(line, index) in form.details" :key="line.key" class="rounded-xl border border-gray-200 dark:border-gray-800 bg-gray-50/60 dark:bg-gray-800/30 p-4">
                            <div class="mb-3 flex items-center justify-between">
                                <span class="text-xs font-semibold tracking-wide text-gray-500 dark:text-gray-400 uppercase">Riga {{ index + 1 }}</span>
                                <div class="flex items-center gap-3">
                                    <span class="text-sm font-semibold tabular-nums">{{ formatMoney(lineTotal(line)) }}</span>
                                    <button
                                        type="button"
                                        class="rounded-md p-1 text-gray-400 dark:text-gray-500 transition hover:bg-red-50 dark:hover:bg-red-500/10 hover:text-red-600 dark:hover:text-red-400 disabled:pointer-events-none disabled:opacity-30"
                                        :disabled="form.details.length === 1"
                                        title="Rimuovi riga"
                                        @click="removeLine(index)"
                                    >
                                        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6" />
                                        </svg>
                                    </button>
                                </div>
                            </div>

                            <div class="grid grid-cols-2 gap-3 sm:grid-cols-12">
                                <div class="col-span-2 sm:col-span-12">
                                    <label :for="`description-${line.key}`" class="label">Descrizione</label>
                                    <input
                                        :id="`description-${line.key}`"
                                        v-model="line.description"
                                        type="text"
                                        required
                                        maxlength="1000"
                                        class="input"
                                        :class="{ 'input-error': fieldError(`details.${index}.description`) }"
                                        placeholder="Es. Consulenza sviluppo software"
                                    />
                                    <p v-if="fieldError(`details.${index}.description`)" class="mt-1 text-xs text-red-600 dark:text-red-400">{{ fieldError(`details.${index}.description`) }}</p>
                                </div>

                                <div class="sm:col-span-2">
                                    <label :for="`quantity-${line.key}`" class="label">Quantità</label>
                                    <input
                                        :id="`quantity-${line.key}`"
                                        v-model.number="line.quantity"
                                        type="number"
                                        min="0.0001"
                                        step="any"
                                        required
                                        class="input"
                                        :class="{ 'input-error': fieldError(`details.${index}.quantity`) }"
                                    />
                                </div>

                                <div class="sm:col-span-2">
                                    <label :for="`unit-${line.key}`" class="label">U.M.</label>
                                    <input :id="`unit-${line.key}`" v-model="line.unit_of_measure" type="text" maxlength="10" class="input" placeholder="pz, h…" />
                                </div>

                                <div class="sm:col-span-3">
                                    <label :for="`price-${line.key}`" class="label">Prezzo unitario €</label>
                                    <input
                                        :id="`price-${line.key}`"
                                        v-model.number="line.unit_price"
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        required
                                        class="input"
                                        :class="{ 'input-error': fieldError(`details.${index}.unit_price`) }"
                                    />
                                </div>

                                <div class="sm:col-span-2">
                                    <label :for="`discount-${line.key}`" class="label">Sconto %</label>
                                    <input
                                        :id="`discount-${line.key}`"
                                        v-model.number="line.discount_percentage"
                                        type="number"
                                        min="0"
                                        max="100"
                                        step="0.01"
                                        class="input"
                                        placeholder="0"
                                    />
                                </div>

                                <div class="sm:col-span-3">
                                    <label :for="`vat-${line.key}`" class="label">IVA</label>
                                    <select :id="`vat-${line.key}`" v-model.number="line.vat_rate" class="input" @change="handleVatRateChange(line)">
                                        <option v-for="rate in VAT_RATES" :key="rate" :value="rate">{{ rate }}%</option>
                                    </select>
                                </div>

                                <div v-if="Number(line.vat_rate) === 0" class="col-span-2 sm:col-span-12">
                                    <label :for="`nature-${line.key}`" class="label">Natura IVA <span class="font-normal text-gray-400 dark:text-gray-500">(obbligatoria con IVA 0%)</span></label>
                                    <select
                                        :id="`nature-${line.key}`"
                                        v-model="line.vat_nature"
                                        required
                                        class="input"
                                        :class="{ 'input-error': fieldError(`details.${index}.vat_nature`) }"
                                    >
                                        <option value="" disabled>Seleziona la natura…</option>
                                        <option v-for="(label, code) in VAT_NATURES" :key="code" :value="code">{{ label }}</option>
                                    </select>
                                    <p v-if="fieldError(`details.${index}.vat_nature`)" class="mt-1 text-xs text-red-600 dark:text-red-400">{{ fieldError(`details.${index}.vat_nature`) }}</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <button type="button" class="btn-secondary mt-4 w-full border-dashed" @click="addLine">
                        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round">
                            <path d="M12 5v14M5 12h14" />
                        </svg>
                        Aggiungi riga
                    </button>
                </section>
            </div>

            <aside class="card sticky top-24 p-6">
                <h2 class="text-base font-semibold">Riepilogo</h2>

                <dl class="mt-4 flex flex-col gap-2 text-sm">
                    <div v-for="row in summary.rows" :key="row.rate" class="flex justify-between text-gray-600 dark:text-gray-400">
                        <dt>Imponibile {{ row.rate }}%</dt>
                        <dd class="tabular-nums">{{ formatMoney(row.taxable) }}</dd>
                    </div>
                    <div class="mt-2 flex justify-between border-t border-gray-200 dark:border-gray-800 pt-3">
                        <dt class="text-gray-600 dark:text-gray-400">Imponibile</dt>
                        <dd class="font-medium tabular-nums">{{ formatMoney(summary.taxableAmount) }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-gray-600 dark:text-gray-400">IVA</dt>
                        <dd class="font-medium tabular-nums">{{ formatMoney(summary.vatAmount) }}</dd>
                    </div>
                    <div class="mt-2 flex items-baseline justify-between border-t border-gray-200 dark:border-gray-800 pt-3">
                        <dt class="font-semibold">Totale</dt>
                        <dd class="text-2xl font-bold tracking-tight tabular-nums">{{ formatMoney(summary.totalAmount) }}</dd>
                    </div>
                </dl>

                <p class="mt-3 text-xs text-gray-400 dark:text-gray-500">Anteprima: i totali definitivi li calcola il server al salvataggio.</p>

                <div class="mt-6 flex flex-col gap-2">
                    <button type="submit" class="btn-primary w-full py-2.5" :disabled="isSubmitting">
                        {{ isSubmitting ? 'Salvataggio…' : isEditing ? 'Salva modifiche' : 'Salva bozza' }}
                    </button>
                    <RouterLink :to="cancelRoute" class="btn-secondary w-full">Annulla</RouterLink>
                </div>
            </aside>
        </div>
    </form>
</template>
