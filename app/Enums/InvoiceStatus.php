<?php

namespace App\Enums;

/**
 * Ciclo di vita e incasso della fattura (primo asse).
 *
 * La trasmissione allo SDI è un asse separato: vedi SdiStatus.
 * Una fattura può essere, per esempio, "consegnata" allo SDI e "pagata in parte".
 */
enum InvoiceStatus: string
{
    case Draft = 'draft';
    case Issued = 'issued';
    case PartiallyPaid = 'partially_paid';
    case Paid = 'paid';
    case Overdue = 'overdue';
    case Disputed = 'disputed';
    case Uncollectible = 'uncollectible';
    case Credited = 'credited';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Bozza',
            self::Issued => 'Emessa',
            self::PartiallyPaid => 'Pagata in parte',
            self::Paid => 'Pagata',
            self::Overdue => 'Scaduta',
            self::Disputed => 'Contestata',
            self::Uncollectible => 'Inesigibile',
            self::Credited => 'Stornata',
        };
    }

    /**
     * La macchina a stati: da ogni stato, verso quali si può andare.
     *
     * - Bozza → Emessa avviene solo con l'emissione, che assegna numero e data.
     * - Stornata: annullata con una nota di credito. Come Pagata, è uno stato finale.
     * - Inesigibile → Pagata: un pagamento tardivo resta possibile.
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Draft => [self::Issued],
            self::Issued => [self::PartiallyPaid, self::Paid, self::Overdue, self::Disputed, self::Credited],
            self::PartiallyPaid => [self::Paid, self::Overdue, self::Disputed],
            self::Overdue => [self::PartiallyPaid, self::Paid, self::Disputed, self::Uncollectible],
            self::Disputed => [self::Issued, self::PartiallyPaid, self::Paid, self::Credited],
            self::Uncollectible => [self::Paid],
            self::Paid, self::Credited => [],
        };
    }

    public function canTransitionTo(self $status): bool
    {
        return in_array($status, $this->allowedTransitions(), true);
    }
}
