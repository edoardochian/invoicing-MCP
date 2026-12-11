<?php

namespace Database\Seeders;

use App\Enums\InvoiceStatus;
use App\Enums\SdiStatus;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceDetail;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Fatture demo degli ultimi 14 mesi, con righe e storico degli stati coerenti.
 *
 * Ogni cambio di stato passa da Invoice::transitionTo() e transitionSdiTo(): il seeder
 * è anche un giro completo della macchina a stati, e un passaggio non consentito
 * lancerebbe InvalidStatusTransition.
 *
 * Il trucco: prima di ogni passaggio "spostiamo l'orologio" con Carbon::setTestNow(),
 * così created_at, updated_at, issue_date e lo storico ricevono date realistiche
 * nel passato senza doverle impostare a mano una per una.
 */
class InvoiceSeeder extends Seeder
{
    private const INVOICE_COUNT = 30;

    /**
     * L'ora reale di inizio del seeding: serve perché "now()" viene spostato a ogni passaggio.
     */
    private Carbon $realNow;

    /**
     * Percorsi del ciclo di vita dopo l'emissione: ogni passaggio con i giorni dal precedente.
     * Il percorso vuoto lascia la fattura "emessa"; null significa "resta in bozza".
     *
     * @var list<list<array{InvoiceStatus, int, int}>|null>
     */
    private const STATUS_PATHS = [
        null,
        [],
        [[InvoiceStatus::Paid, 10, 40]],
        [[InvoiceStatus::Paid, 10, 40]],
        [[InvoiceStatus::PartiallyPaid, 10, 20], [InvoiceStatus::Paid, 10, 30]],
        [[InvoiceStatus::Overdue, 31, 31]],
        [[InvoiceStatus::Overdue, 31, 31], [InvoiceStatus::Paid, 5, 20]],
        [[InvoiceStatus::Overdue, 31, 31], [InvoiceStatus::Uncollectible, 60, 90]],
        [[InvoiceStatus::Disputed, 5, 15]],
        [[InvoiceStatus::Disputed, 5, 15], [InvoiceStatus::Issued, 5, 10], [InvoiceStatus::Paid, 5, 20]],
        [[InvoiceStatus::Disputed, 5, 15], [InvoiceStatus::Credited, 3, 10]],
    ];

    /**
     * Percorsi della trasmissione SDI, che parte il giorno dell'emissione.
     * Lo scarto (NS) è seguito da un reinvio corretto, come succede davvero.
     *
     * @var list<list<array{SdiStatus, int, int}>>
     */
    private const SDI_PATHS = [
        [[SdiStatus::Sent, 0, 0], [SdiStatus::Delivered, 1, 2]],
        [[SdiStatus::Sent, 0, 0], [SdiStatus::Delivered, 1, 2]],
        [[SdiStatus::Sent, 0, 0], [SdiStatus::Delivered, 1, 2]],
        [[SdiStatus::Sent, 0, 0], [SdiStatus::NotDelivered, 1, 3]],
        [[SdiStatus::Sent, 0, 0], [SdiStatus::Rejected, 1, 2], [SdiStatus::Sent, 1, 2], [SdiStatus::Delivered, 1, 2]],
        [[SdiStatus::Sent, 0, 0], [SdiStatus::Delivered, 1, 2], [SdiStatus::Accepted, 3, 10]],
        [[SdiStatus::Sent, 0, 0], [SdiStatus::Delivered, 1, 2], [SdiStatus::DeadlinePassed, 15, 15]],
    ];

    /**
     * Motivazioni per i passaggi che di solito ne hanno una.
     *
     * @var array<string, string>
     */
    private const REASONS = [
        'partially_paid' => 'Ricevuto acconto tramite bonifico.',
        'overdue' => 'Scadenza superata senza pagamento.',
        'disputed' => 'Il cliente contesta le ore fatturate.',
        'uncollectible' => 'Cliente irreperibile, credito passato a perdita.',
        'credited' => 'Stornata con nota di credito.',
        'rejected' => 'Codice 00305: partita IVA del cessionario non valida.',
        'not_delivered' => 'Casella del destinatario non raggiungibile: fattura disponibile nel cassetto fiscale.',
    ];

    /**
     * Servizi da cui pescare le righe: descrizione, unità di misura, prezzo minimo e massimo.
     *
     * @var list<array{string, string|null, int, int}>
     */
    private const SERVICES = [
        ['Consulenza sviluppo software', 'h', 50, 90],
        ['Analisi dei requisiti', 'h', 60, 100],
        ['Manutenzione evolutiva applicativo', 'h', 45, 70],
        ['Canone hosting mensile', 'mese', 20, 150],
        ['Licenza software annuale', 'pz', 200, 1200],
        ['Formazione del personale', 'gg', 400, 800],
        ['Assistenza sistemistica', 'h', 40, 65],
        ['Progettazione interfaccia grafica', 'h', 50, 80],
    ];

    public function run(): void
    {
        $this->realNow = Carbon::now();
        $users = User::all();
        $customers = Customer::all();

        /** @var array<int, int> $lastNumberByYear */
        $lastNumberByYear = [];

        $creationDates = collect(range(1, self::INVOICE_COUNT))
            ->map(fn (): Carbon => Carbon::instance(fake()->dateTimeBetween('-14 months', '-1 day')))
            ->sort()
            ->values();

        try {
            foreach ($creationDates as $createdAt) {
                $this->seedInvoice($createdAt, $users, $customers, $lastNumberByYear);
            }
        } finally {
            Carbon::setTestNow();
        }
    }

    /**
     * @param  Collection<int, User>  $users
     * @param  Collection<int, Customer>  $customers
     * @param  array<int, int>  $lastNumberByYear
     */
    private function seedInvoice(Carbon $createdAt, Collection $users, Collection $customers, array &$lastNumberByYear): void
    {
        Carbon::setTestNow($createdAt);

        $isCreditNote = fake()->boolean(10);

        $invoice = new Invoice([
            'customer_id' => $customers->random()->id,
            'document_type' => $isCreditNote ? 'TD04' : 'TD01',
            'notes' => fake()->boolean(25) ? 'Pagamento tramite bonifico bancario a 30 giorni.' : null,
        ]);
        $invoice->status = InvoiceStatus::Draft;
        $invoice->save();

        $this->seedDetails($invoice);

        $invoice->statusHistory()->create([
            'from_status' => null,
            'to_status' => InvoiceStatus::Draft->value,
            'changed_by' => $users->random()->id,
        ]);

        $statusPath = fake()->randomElement(self::STATUS_PATHS);
        $issuedAt = $createdAt->copy()->addDay();

        if ($statusPath === null || $issuedAt->greaterThan($this->realNow)) {
            return;
        }

        Carbon::setTestNow($issuedAt);
        $invoice->fiscal_year = $issuedAt->year;
        $invoice->number = (string) ($lastNumberByYear[$issuedAt->year] = ($lastNumberByYear[$issuedAt->year] ?? 0) + 1);
        $invoice->issue_date = $issuedAt;
        $invoice->due_date = $issuedAt->copy()->addDays(30);
        $invoice->transitionTo(InvoiceStatus::Issued, $users->random());

        $this->walk($issuedAt, fake()->randomElement(self::SDI_PATHS), function (SdiStatus $status) use ($invoice): void {
            $invoice->transitionSdiTo($status, null, self::REASONS[$status->value] ?? null);
        });

        $this->walk($issuedAt, $isCreditNote ? [] : $statusPath, function (InvoiceStatus $status) use ($invoice, $users): void {
            $invoice->transitionTo($status, $users->random(), self::REASONS[$status->value] ?? null);
        });
    }

    /**
     * Applica i passaggi di un percorso uno dopo l'altro, ciascuno alla sua data,
     * fermandosi al primo che cadrebbe nel futuro.
     *
     * Gli esiti SDI non hanno utente: li comunica il sistema, non una persona.
     *
     * @template TStatus of InvoiceStatus|SdiStatus
     *
     * @param  list<array{TStatus, int, int}>  $path
     * @param  callable(TStatus): void  $apply
     */
    private function walk(Carbon $startAt, array $path, callable $apply): void
    {
        $changedAt = $startAt->copy();

        foreach ($path as [$status, $minDays, $maxDays]) {
            $changedAt = $changedAt->copy()->addDays(fake()->numberBetween($minDays, $maxDays))->addMinutes(fake()->numberBetween(1, 600));

            if ($changedAt->greaterThan($this->realNow)) {
                return;
            }

            Carbon::setTestNow($changedAt);
            $apply($status);
        }
    }

    /**
     * Da 1 a 5 righe; ogni tanto una riga esente IVA (aliquota 0 con natura N4).
     */
    private function seedDetails(Invoice $invoice): void
    {
        $lineCount = fake()->numberBetween(1, 5);

        foreach (range(1, $lineCount) as $lineNumber) {
            [$description, $unitOfMeasure, $minPrice, $maxPrice] = fake()->randomElement(self::SERVICES);
            $quantity = fake()->numberBetween(1, 20);
            $unitPrice = fake()->numberBetween($minPrice, $maxPrice);
            $discountPercentage = fake()->boolean(15) ? fake()->randomElement([5, 10, 15]) : null;
            $isVatExempt = fake()->boolean(10);

            InvoiceDetail::factory()->for($invoice)->create([
                'line_number' => $lineNumber,
                'description' => $description,
                'quantity' => $quantity,
                'unit_of_measure' => $unitOfMeasure,
                'unit_price' => $unitPrice,
                'discount_percentage' => $discountPercentage,
                'total_price' => InvoiceDetail::calculateTotalPrice($quantity, $unitPrice, $discountPercentage),
                'vat_rate' => $isVatExempt ? 0 : 22,
                'vat_nature' => $isVatExempt ? 'N4' : null,
            ]);
        }

        $invoice->recalculateTotals();
    }
}
