/**
 * Etichette e regole di dominio delle fatture lato frontend.
 */

/** Ciclo di vita e incasso: deve combaciare con app/Enums/InvoiceStatus.php. */
export const STATUSES = {
    draft: { label: 'Bozza', tone: 'bg-gray-100 dark:bg-gray-800 text-gray-700 dark:text-gray-300 ring-gray-500/20 dark:ring-gray-400/20' },
    issued: { label: 'Emessa', tone: 'bg-sky-50 dark:bg-sky-500/10 text-sky-700 dark:text-sky-300 ring-sky-600/20 dark:ring-sky-400/30' },
    partially_paid: { label: 'Pagata in parte', tone: 'bg-teal-50 dark:bg-teal-500/10 text-teal-700 dark:text-teal-300 ring-teal-600/20 dark:ring-teal-400/30' },
    paid: { label: 'Pagata', tone: 'bg-emerald-50 dark:bg-emerald-500/10 text-emerald-700 dark:text-emerald-300 ring-emerald-600/20 dark:ring-emerald-400/30' },
    overdue: { label: 'Scaduta', tone: 'bg-red-50 dark:bg-red-500/10 text-red-700 dark:text-red-300 ring-red-600/20 dark:ring-red-400/30' },
    disputed: { label: 'Contestata', tone: 'bg-orange-50 dark:bg-orange-500/10 text-orange-700 dark:text-orange-300 ring-orange-600/20 dark:ring-orange-400/30' },
    uncollectible: { label: 'Inesigibile', tone: 'bg-rose-50 dark:bg-rose-500/10 text-rose-700 dark:text-rose-300 ring-rose-600/20 dark:ring-rose-400/30' },
    credited: { label: 'Stornata', tone: 'bg-gray-100 dark:bg-gray-800 text-gray-600 dark:text-gray-400 ring-gray-500/20 dark:ring-gray-400/20' },
};

/** Esito della trasmissione SDI: deve combaciare con app/Enums/SdiStatus.php. */
export const SDI_STATUSES = {
    sent: { label: 'Inviata allo SDI', tone: 'bg-violet-50 dark:bg-violet-500/10 text-violet-700 dark:text-violet-300 ring-violet-600/20 dark:ring-violet-400/30' },
    rejected: { label: 'Scartata (NS)', tone: 'bg-red-50 dark:bg-red-500/10 text-red-700 dark:text-red-300 ring-red-600/20 dark:ring-red-400/30' },
    delivered: { label: 'Consegnata (RC)', tone: 'bg-emerald-50 dark:bg-emerald-500/10 text-emerald-700 dark:text-emerald-300 ring-emerald-600/20 dark:ring-emerald-400/30' },
    not_delivered: { label: 'Mancata consegna (MC)', tone: 'bg-amber-50 dark:bg-amber-500/10 text-amber-700 dark:text-amber-300 ring-amber-600/20 dark:ring-amber-400/30' },
    accepted: { label: 'Accettata (EC01)', tone: 'bg-emerald-50 dark:bg-emerald-500/10 text-emerald-700 dark:text-emerald-300 ring-emerald-600/20 dark:ring-emerald-400/30' },
    refused: { label: 'Rifiutata (EC02)', tone: 'bg-red-50 dark:bg-red-500/10 text-red-700 dark:text-red-300 ring-red-600/20 dark:ring-red-400/30' },
    deadline_passed: { label: 'Decorrenza termini (DT)', tone: 'bg-gray-100 dark:bg-gray-800 text-gray-700 dark:text-gray-300 ring-gray-500/20 dark:ring-gray-400/20' },
};

/**
 * Etichetta di uno stato dello storico, guardando su quale asse è avvenuto il cambio.
 */
export function statusChangeLabel(field, value) {
    const statuses = field === 'sdi_status' ? SDI_STATUSES : STATUSES;

    return statuses[value]?.label ?? value;
}

export const DOCUMENT_TYPES = {
    TD01: 'Fattura',
    TD02: 'Acconto/anticipo su fattura',
    TD03: 'Acconto/anticipo su parcella',
    TD04: 'Nota di credito',
    TD05: 'Nota di debito',
    TD06: 'Parcella',
    TD24: 'Fattura differita (beni)',
    TD25: 'Fattura differita (servizi)',
};

export const VAT_RATES = [22, 10, 5, 4, 0];

export const VAT_NATURES = {
    N1: 'N1 – Escluse ex art. 15',
    'N2.1': 'N2.1 – Non soggette (artt. 7-7septies)',
    'N2.2': 'N2.2 – Non soggette (altri casi)',
    'N3.1': 'N3.1 – Non imponibili: esportazioni',
    'N3.2': 'N3.2 – Non imponibili: cessioni intracomunitarie',
    'N3.3': 'N3.3 – Non imponibili: verso San Marino',
    'N3.4': 'N3.4 – Non imponibili: assimilate a esportazioni',
    'N3.5': 'N3.5 – Non imponibili: dichiarazione d\'intento',
    'N3.6': 'N3.6 – Non imponibili: altre operazioni',
    N4: 'N4 – Esenti',
    N5: 'N5 – Regime del margine',
    'N6.1': 'N6.1 – Reverse charge: rottami',
    'N6.2': 'N6.2 – Reverse charge: oro e argento',
    'N6.3': 'N6.3 – Reverse charge: subappalto edilizia',
    'N6.4': 'N6.4 – Reverse charge: fabbricati',
    'N6.5': 'N6.5 – Reverse charge: telefoni cellulari',
    'N6.6': 'N6.6 – Reverse charge: prodotti elettronici',
    'N6.7': 'N6.7 – Reverse charge: prestazioni comparto edile',
    'N6.8': 'N6.8 – Reverse charge: settore energetico',
    'N6.9': 'N6.9 – Reverse charge: altri casi',
    N7: 'N7 – IVA assolta in altro stato UE',
};

/**
 * Titolo leggibile: "Fattura 12/2026" se emessa, "Bozza #5" se ancora in bozza.
 */
export function invoiceTitle(invoice) {
    const documentLabel = DOCUMENT_TYPES[invoice.document_type] ?? invoice.document_type;

    return invoice.number ? `${documentLabel} ${invoice.number}/${invoice.fiscal_year}` : `Bozza #${invoice.id}`;
}

export function lineTotal(line) {
    const discountMultiplier = 1 - Number(line.discount_percentage || 0) / 100;

    return round2(Number(line.quantity || 0) * Number(line.unit_price || 0) * discountMultiplier);
}

/**
 * Riepilogo IVA per aliquota, con lo stesso algoritmo del backend
 * (IVA arrotondata per aliquota, non per riga).
 *
 * Nel form serve come anteprima: il calcolo che conta resta quello del server.
 */
export function vatSummary(lines) {
    const taxableByRate = new Map();

    lines.forEach((line) => {
        const rate = Number(line.vat_rate || 0);
        const total = line.total_price !== undefined ? Number(line.total_price) : lineTotal(line);

        taxableByRate.set(rate, round2((taxableByRate.get(rate) ?? 0) + total));
    });

    const rows = [...taxableByRate.entries()]
        .sort(([rateA], [rateB]) => rateB - rateA)
        .map(([rate, taxable]) => ({ rate, taxable, vat: round2((taxable * rate) / 100) }));

    const taxableAmount = round2(rows.reduce((sum, row) => sum + row.taxable, 0));
    const vatAmount = round2(rows.reduce((sum, row) => sum + row.vat, 0));

    return { rows, taxableAmount, vatAmount, totalAmount: round2(taxableAmount + vatAmount) };
}

function round2(value) {
    return Math.round((value + Number.EPSILON) * 100) / 100;
}
