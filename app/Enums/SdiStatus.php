<?php

namespace App\Enums;

/**
 * Esito della trasmissione al Sistema di Interscambio (secondo asse).
 *
 * NULL nel database significa "non ancora trasmessa". Ogni stato dopo l'invio
 * corrisponde a una notifica ufficiale dello SDI.
 */
enum SdiStatus: string
{
    case Sent = 'sent';
    case Rejected = 'rejected';
    case Delivered = 'delivered';
    case NotDelivered = 'not_delivered';
    case Accepted = 'accepted';
    case Refused = 'refused';
    case DeadlinePassed = 'deadline_passed';

    public function label(): string
    {
        return match ($this) {
            self::Sent => 'Inviata allo SDI',
            self::Rejected => 'Scartata',
            self::Delivered => 'Consegnata',
            self::NotDelivered => 'Mancata consegna',
            self::Accepted => 'Accettata',
            self::Refused => 'Rifiutata',
            self::DeadlinePassed => 'Decorrenza termini',
        };
    }

    /**
     * Codice della notifica SDI che porta in questo stato (null per l'invio).
     */
    public function notificationCode(): ?string
    {
        return match ($this) {
            self::Sent => null,
            self::Rejected => 'NS',
            self::Delivered => 'RC',
            self::NotDelivered => 'MC',
            self::Accepted => 'NE EC01',
            self::Refused => 'NE EC02',
            self::DeadlinePassed => 'DT',
        };
    }

    /**
     * - Scartata (NS): la fattura si considera non emessa; si corregge e si reinvia.
     * - Mancata consegna (MC): la fattura è comunque valida, il cliente la trova nel cassetto fiscale.
     * - Accettata, Rifiutata, Decorrenza termini: esiti previsti solo verso la Pubblica Amministrazione.
     *
     * @return list<self>
     */
    public static function allowedTransitionsFrom(?self $current): array
    {
        return match ($current) {
            null, self::Rejected => [self::Sent],
            self::Sent => [self::Rejected, self::Delivered, self::NotDelivered],
            self::Delivered => [self::Accepted, self::Refused, self::DeadlinePassed],
            self::NotDelivered, self::Accepted, self::Refused, self::DeadlinePassed => [],
        };
    }

    public static function canTransition(?self $from, self $to): bool
    {
        return in_array($to, self::allowedTransitionsFrom($from), true);
    }
}
