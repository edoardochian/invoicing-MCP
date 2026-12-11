/**
 * Formattazione all'italiana di importi e date.
 * Gli importi arrivano dal backend come stringhe ("244.00"): qui diventano "€ 244,00".
 */

export function formatMoney(amount, currency = 'EUR') {
    return new Intl.NumberFormat('it-IT', { style: 'currency', currency: currency || 'EUR', useGrouping: 'always' }).format(Number(amount ?? 0));
}

export function formatNumber(value, maximumFractionDigits = 4) {
    return new Intl.NumberFormat('it-IT', { maximumFractionDigits, useGrouping: 'always' }).format(Number(value ?? 0));
}

export function formatDate(isoDate) {
    if (!isoDate) {
        return '—';
    }

    return new Intl.DateTimeFormat('it-IT', { day: '2-digit', month: 'short', year: 'numeric' }).format(new Date(isoDate));
}

export function formatDateTime(isoDateTime) {
    if (!isoDateTime) {
        return '—';
    }

    return new Intl.DateTimeFormat('it-IT', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(isoDateTime));
}
