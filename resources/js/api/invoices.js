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

/**
 * POST /api/v1/invoices/{id}/status → cambia lo stato del ciclo di vita (pagata, scaduta…).
 */
export async function changeInvoiceStatus(id, status, reason = null) {
    return (await apiRequest(`/invoices/${id}/status`, { method: 'POST', body: { status, reason } })).data;
}

/**
 * POST /api/v1/invoices/{id}/sdi-status → registra un esito SDI (per ora simulato a mano).
 */
export async function changeInvoiceSdiStatus(id, sdiStatus, reason = null) {
    return (await apiRequest(`/invoices/${id}/sdi-status`, { method: 'POST', body: { sdi_status: sdiStatus, reason } })).data;
}

export function deleteInvoice(id) {
    return apiRequest(`/invoices/${id}`, { method: 'DELETE' });
}
