<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { useRouter } from 'vue-router';
import { createCustomer, deleteCustomer, getCustomer, updateCustomer } from '../api/customers';
import ErrorAlert from '../components/ErrorAlert.vue';
import LoadingState from '../components/LoadingState.vue';
import { auth } from '../stores/auth';

/** `id` arriva dall'URL /customers/:id; in /customers/new non c'è e siamo in creazione. */
const props = defineProps({
    id: { type: String, default: null },
});

const router = useRouter();
const isEditing = computed(() => props.id !== null);

/** Senza customers.manage la scheda si consulta soltanto (la creazione è già bloccata dal router). */
const isReadOnly = computed(() => !auth.can('customers.manage'));

/** Azienda (Denominazione) o persona fisica (Nome + Cognome): la FatturaPA vuole l'uno o l'altro. */
const kind = ref('company');

const form = reactive({
    company_name: '',
    first_name: '',
    last_name: '',
    vat_country: 'IT',
    vat_number: '',
    tax_code: '',
    sdi_code: '',
    pec: '',
    address: '',
    street_number: '',
    postal_code: '',
    city: '',
    province: '',
    country: 'IT',
});

const loadedCustomer = ref(null);
const isLoading = ref(isEditing.value);
const loadErrorMessage = ref(null);
const isSubmitting = ref(false);
const isDeleting = ref(false);
const submitError = ref(null);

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
    if (!isEditing.value) {
        return;
    }

    try {
        const customer = await getCustomer(props.id);
        loadedCustomer.value = customer;
        kind.value = customer.company_name ? 'company' : 'person';

        Object.keys(form).forEach((field) => {
            form[field] = customer[field] ?? '';
        });
    } catch (error) {
        loadErrorMessage.value = error.status === 404 ? 'Cliente non trovato.' : error.message;
    } finally {
        isLoading.value = false;
    }
});

/**
 * Campi vuoti → null, e solo i campi del nome che corrispondono al tipo scelto:
 * il server rifiuta un cliente con sia la ragione sociale sia nome e cognome.
 */
function buildPayload() {
    const payload = Object.fromEntries(Object.entries(form).map(([field, value]) => [field, value === '' ? null : value]));

    if (kind.value === 'company') {
        payload.first_name = null;
        payload.last_name = null;
    } else {
        payload.company_name = null;
    }

    return payload;
}

async function handleSubmit() {
    submitError.value = null;
    isSubmitting.value = true;

    try {
        if (isEditing.value) {
            await updateCustomer(props.id, buildPayload());
        } else {
            await createCustomer(buildPayload());
        }

        router.push({ name: 'customers.index' });
    } catch (error) {
        submitError.value = error;
        window.scrollTo({ top: 0, behavior: 'smooth' });
    } finally {
        isSubmitting.value = false;
    }
}

async function handleDelete() {
    if (!window.confirm(`Eliminare definitivamente ${loadedCustomer.value.display_name}?`)) {
        return;
    }

    isDeleting.value = true;
    submitError.value = null;

    try {
        await deleteCustomer(props.id);
        router.push({ name: 'customers.index' });
    } catch (error) {
        submitError.value = error;
    } finally {
        isDeleting.value = false;
    }
}

const isItalian = computed(() => form.country.toUpperCase() === 'IT');
</script>

<template>
    <LoadingState v-if="isLoading" />

    <div v-else-if="loadErrorMessage" class="flex flex-col gap-4">
        <ErrorAlert :message="loadErrorMessage" />
        <RouterLink :to="{ name: 'customers.index' }" class="btn-secondary self-start">Torna ai clienti</RouterLink>
    </div>

    <form v-else class="flex max-w-3xl flex-col gap-6" @submit.prevent="handleSubmit">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <RouterLink :to="{ name: 'customers.index' }" class="text-sm font-medium text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-200">← Clienti</RouterLink>
                <h1 class="mt-2 text-2xl font-bold tracking-tight">
                    {{ isEditing ? loadedCustomer.display_name : 'Nuovo cliente' }}
                </h1>
                <p v-if="isEditing" class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    {{ loadedCustomer.invoices_count }} {{ loadedCustomer.invoices_count === 1 ? 'fattura' : 'fatture' }}
                </p>
            </div>
            <button
                v-if="isEditing && !isReadOnly"
                type="button"
                class="btn-danger"
                :disabled="isDeleting || loadedCustomer.invoices_count > 0"
                :title="loadedCustomer.invoices_count > 0 ? 'Un cliente con fatture non si può eliminare' : ''"
                @click="handleDelete"
            >
                {{ isDeleting ? 'Eliminazione…' : 'Elimina' }}
            </button>
        </div>

        <ErrorAlert :message="submitErrorMessage" />

        <p v-if="isReadOnly" class="text-sm text-gray-500 dark:text-gray-400">Il tuo ruolo consente solo di consultare i clienti.</p>

        <fieldset :disabled="isReadOnly" class="flex min-w-0 flex-col gap-6">
            <section class="card p-6">
                <h2 class="text-base font-semibold">Anagrafica</h2>

                <div class="mt-5 inline-flex rounded-lg border border-gray-200 dark:border-gray-800 p-1 text-sm">
                    <button
                        v-for="(label, value) in { company: 'Azienda', person: 'Persona fisica' }"
                        :key="value"
                        type="button"
                        class="rounded-md px-3 py-1.5 font-medium transition disabled:cursor-not-allowed"
                        :class="kind === value ? 'bg-gray-100 dark:bg-gray-800 text-gray-900 dark:text-gray-100' : 'text-gray-500 dark:text-gray-400 disabled:opacity-40'"
                        @click="kind = value"
                    >
                        {{ label }}
                    </button>
                </div>

                <div class="mt-5 grid gap-5 sm:grid-cols-2">
                    <div v-if="kind === 'company'" class="sm:col-span-2">
                        <label for="company_name" class="label">Ragione sociale</label>
                        <input id="company_name" v-model="form.company_name" type="text" required maxlength="80" class="input" :class="{ 'input-error': fieldError('company_name') }" />
                        <p v-if="fieldError('company_name')" class="mt-1 text-xs text-red-600 dark:text-red-400">{{ fieldError('company_name') }}</p>
                    </div>

                    <template v-else>
                        <div>
                            <label for="first_name" class="label">Nome</label>
                            <input id="first_name" v-model="form.first_name" type="text" required maxlength="60" class="input" :class="{ 'input-error': fieldError('first_name') }" />
                            <p v-if="fieldError('first_name')" class="mt-1 text-xs text-red-600 dark:text-red-400">{{ fieldError('first_name') }}</p>
                        </div>
                        <div>
                            <label for="last_name" class="label">Cognome</label>
                            <input id="last_name" v-model="form.last_name" type="text" required maxlength="60" class="input" :class="{ 'input-error': fieldError('last_name') }" />
                            <p v-if="fieldError('last_name')" class="mt-1 text-xs text-red-600 dark:text-red-400">{{ fieldError('last_name') }}</p>
                        </div>
                    </template>

                    <div class="grid grid-cols-4 gap-3">
                        <div>
                            <label for="vat_country" class="label">Paese</label>
                            <input id="vat_country" v-model="form.vat_country" type="text" maxlength="2" class="input uppercase" />
                        </div>
                        <div class="col-span-3">
                            <label for="vat_number" class="label">Partita IVA</label>
                            <input id="vat_number" v-model="form.vat_number" type="text" maxlength="28" class="input" :class="{ 'input-error': fieldError('vat_number') }" />
                        </div>
                        <p v-if="fieldError('vat_number')" class="col-span-4 -mt-2 text-xs text-red-600 dark:text-red-400">{{ fieldError('vat_number') }}</p>
                    </div>

                    <div>
                        <label for="tax_code" class="label">Codice fiscale</label>
                        <input id="tax_code" v-model="form.tax_code" type="text" maxlength="16" class="input uppercase" :class="{ 'input-error': fieldError('tax_code') }" />
                        <p v-if="fieldError('tax_code')" class="mt-1 text-xs text-red-600 dark:text-red-400">{{ fieldError('tax_code') }}</p>
                    </div>
                </div>
                <p class="mt-3 text-xs text-gray-400 dark:text-gray-500">Serve almeno uno tra partita IVA e codice fiscale.</p>
            </section>

            <section class="card p-6">
                <h2 class="text-base font-semibold">Recapito SDI</h2>
                <div class="mt-5 grid gap-5 sm:grid-cols-2">
                    <div>
                        <label for="sdi_code" class="label">Codice destinatario</label>
                        <input id="sdi_code" v-model="form.sdi_code" type="text" maxlength="7" class="input uppercase" placeholder="0000000" :class="{ 'input-error': fieldError('sdi_code') }" />
                        <p v-if="fieldError('sdi_code')" class="mt-1 text-xs text-red-600 dark:text-red-400">{{ fieldError('sdi_code') }}</p>
                    </div>
                    <div>
                        <label for="pec" class="label">PEC</label>
                        <input id="pec" v-model="form.pec" type="email" maxlength="255" class="input" :class="{ 'input-error': fieldError('pec') }" />
                        <p v-if="fieldError('pec')" class="mt-1 text-xs text-red-600 dark:text-red-400">{{ fieldError('pec') }}</p>
                    </div>
                </div>
                <p class="mt-3 text-xs text-gray-400 dark:text-gray-500">Per i privati senza PEC lascia "0000000": la fattura arriva nel loro cassetto fiscale.</p>
            </section>

            <section class="card p-6">
                <h2 class="text-base font-semibold">Sede</h2>
                <div class="mt-5 grid gap-5 sm:grid-cols-6">
                    <div class="sm:col-span-4">
                        <label for="address" class="label">Indirizzo</label>
                        <input id="address" v-model="form.address" type="text" required maxlength="60" class="input" :class="{ 'input-error': fieldError('address') }" />
                        <p v-if="fieldError('address')" class="mt-1 text-xs text-red-600 dark:text-red-400">{{ fieldError('address') }}</p>
                    </div>
                    <div class="sm:col-span-2">
                        <label for="street_number" class="label">Civico</label>
                        <input id="street_number" v-model="form.street_number" type="text" maxlength="8" class="input" />
                    </div>
                    <div class="sm:col-span-2">
                        <label for="postal_code" class="label">CAP</label>
                        <input id="postal_code" v-model="form.postal_code" type="text" required maxlength="5" inputmode="numeric" class="input" :class="{ 'input-error': fieldError('postal_code') }" />
                        <p v-if="fieldError('postal_code')" class="mt-1 text-xs text-red-600 dark:text-red-400">{{ fieldError('postal_code') }}</p>
                    </div>
                    <div class="sm:col-span-2">
                        <label for="city" class="label">Comune</label>
                        <input id="city" v-model="form.city" type="text" required maxlength="60" class="input" :class="{ 'input-error': fieldError('city') }" />
                        <p v-if="fieldError('city')" class="mt-1 text-xs text-red-600 dark:text-red-400">{{ fieldError('city') }}</p>
                    </div>
                    <div>
                        <label for="province" class="label">Prov.</label>
                        <input id="province" v-model="form.province" type="text" maxlength="2" :required="isItalian" class="input uppercase" :class="{ 'input-error': fieldError('province') }" />
                    </div>
                    <div>
                        <label for="country" class="label">Nazione</label>
                        <input id="country" v-model="form.country" type="text" required maxlength="2" class="input uppercase" />
                    </div>
                    <p v-if="fieldError('province')" class="text-xs text-red-600 dark:text-red-400 sm:col-span-6">{{ fieldError('province') }}</p>
                </div>
            </section>
        </fieldset>

        <div class="flex justify-end gap-2">
            <RouterLink :to="{ name: 'customers.index' }" class="btn-secondary">{{ isReadOnly ? 'Torna ai clienti' : 'Annulla' }}</RouterLink>
            <button v-if="!isReadOnly" type="submit" class="btn-primary" :disabled="isSubmitting">
                {{ isSubmitting ? 'Salvataggio…' : isEditing ? 'Salva modifiche' : 'Crea cliente' }}
            </button>
        </div>
    </form>
</template>
