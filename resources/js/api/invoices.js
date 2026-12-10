import { apiRequest } from './client';

/**
 * Una funzione per ogni endpoint di /api/v1/invoices.
 * Le pagine Vue chiamano queste funzioni e non sanno nulla di URL o header.
 */

export function listInvoices({ page = 1, status = '' } = {}) {
    return apiRequest('/invoices', { query: { page, status } });
}

export async function getInvoice(id) {
    return (await apiRequest(`/invoices/${id}`)).data;
}

export async function createInvoice(payload) {
    return (await apiRequest('/invoices', { method: 'POST', body: payload })).data;
}

export async function updateInvoice(id, payload) {
    return (await apiRequest(`/invoices/${id}`, { method: 'PUT', body: payload })).data;
}

/**
 * POST /api/v1/invoices/{id}/issue → la bozza diventa "emessa" e riceve numero e data.
 */
export async function issueInvoice(id) {
    return (await apiRequest(`/invoices/${id}/issue`, { method: 'POST' })).data;
}

export function deleteInvoice(id) {
    return apiRequest(`/invoices/${id}`, { method: 'DELETE' });
}
