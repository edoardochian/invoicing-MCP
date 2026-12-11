import { apiRequest } from './client';

/**
 * Una funzione per ogni endpoint di /api/v1/customers.
 */

export function listCustomers({ page = 1, search = '', perPage = 15 } = {}) {
    return apiRequest('/customers', { query: { page, search, per_page: perPage } });
}

export async function getCustomer(id) {
    return (await apiRequest(`/customers/${id}`)).data;
}

export async function createCustomer(payload) {
    return (await apiRequest('/customers', { method: 'POST', body: payload })).data;
}

export async function updateCustomer(id, payload) {
    return (await apiRequest(`/customers/${id}`, { method: 'PUT', body: payload })).data;
}

/**
 * Il server rifiuta (403) l'eliminazione di un cliente che ha fatture.
 */
export function deleteCustomer(id) {
    return apiRequest(`/customers/${id}`, { method: 'DELETE' });
}
