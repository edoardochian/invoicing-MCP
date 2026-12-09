import { auth } from '../stores/auth';

const API_BASE_PATH = '/api/v1';

/**
 * Errore restituito dal backend, con lo status HTTP e gli eventuali errori
 * di validazione per campo (risposta 422 di Laravel).
 */
export class ApiError extends Error {
    constructor(status, message, fieldErrors = {}) {
        super(message);
        this.status = status;
        this.fieldErrors = fieldErrors;
    }

    /**
     * Primo messaggio di errore per un campo, es. fieldError('details.0.vat_nature').
     */
    fieldError(field) {
        return this.fieldErrors[field]?.[0] ?? null;
    }
}

let handleUnauthorized = () => {};

/**
 * Cosa fare quando il backend risponde 401 (token mancante, scaduto o revocato).
 * Lo imposta app.js, così il client non dipende dal router.
 */
export function onUnauthorized(callback) {
    handleUnauthorized = callback;
}

/**
 * Unico punto da cui passano tutte le chiamate al backend.
 *
 * Aggiunge sempre `Accept: application/json` (così Laravel risponde in JSON anche
 * in caso di errore) e l'header `Authorization: Bearer <token>` se siamo loggati.
 */
export async function apiRequest(path, { method = 'GET', body, query } = {}) {
    const url = new URL(API_BASE_PATH + path, window.location.origin);

    Object.entries(query ?? {}).forEach(([key, value]) => {
        if (value !== undefined && value !== null && value !== '') {
            url.searchParams.set(key, value);
        }
    });

    const headers = { Accept: 'application/json' };

    if (body !== undefined) {
        headers['Content-Type'] = 'application/json';
    }

    if (auth.token) {
        headers.Authorization = `Bearer ${auth.token}`;
    }

    const response = await fetch(url, {
        method,
        headers,
        body: body !== undefined ? JSON.stringify(body) : undefined,
    });

    if (response.status === 204) {
        return null;
    }

    const payload = await response.json().catch(() => ({}));

    if (!response.ok) {
        if (response.status === 401 && auth.token) {
            auth.clear();
            handleUnauthorized();
        }

        throw new ApiError(response.status, payload.message ?? 'Si è verificato un errore imprevisto.', payload.errors ?? {});
    }

    return payload;
}
