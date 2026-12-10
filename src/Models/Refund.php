<?php

namespace Platform\Reservation\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Platform\Reservation\Models\Concerns\BelongsToTeam;

/**
 * Ein Rückfluss: Geld, das zu einer bezahlten Bestellung zurückgegangen ist.
 *
 * An der Zahlung steht nur die SUMME (Payment::refunded_amount). Die reicht
 * fürs Backoffice, nicht für die Buchhaltung: Dort zählt der Tag, an dem das
 * Geld zurückging, und zwei Teilerstattungen sind zwei Buchungen. Deshalb je
 * Vorgang eine Zeile – und nie eine Änderung an einer bestehenden. Was hier
 * steht, kann schon in einem exportierten Stapel stehen.
 *
 * Mit eigener team_id und BelongsToTeam: Der Export fragt diese Tabelle
 * direkt nach Zeitraum ab, nicht über die Bestellung.
 */
class Refund extends Model
{
    use BelongsToTeam;

    public const KIND_REFUND     = 'refund';      // erstattet – von uns oder im Mollie-Dashboard
    public const KIND_CHARGEBACK = 'chargeback';  // die Bank hat zurückgebucht

    protected $table = 'reservation_refunds';

    protected $fillable = [
        'team_id',
        'order_id',
        'payment_id',
        'kind',
        'amount',
        'booked_at',
    ];

    protected $casts = [
        'amount'    => 'decimal:2',
        'booked_at' => 'datetime',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'payment_id');
    }

    public function istRueckbelastung(): bool
    {
        return $this->kind === self::KIND_CHARGEBACK;
    }

    /**
     * Den Stand von Mollie mit dem abgleichen, was schon festgehalten ist.
     *
     * Mollie meldet, was INSGESAMT zurückging, nicht den einzelnen Vorgang –
     * und meldet es bei jedem Webhook wieder. Festgehalten wird deshalb nur
     * der Unterschied zu dem, was schon da ist. Ein zweiter Lauf mit derselben
     * Summe schreibt nichts.
     *
     * Die Zahlung wird dabei gesperrt: Zwei Webhooks zur selben Sekunde sähen
     * sonst beide „noch nichts festgehalten" und schrieben den Betrag doppelt
     * – in einen Stapel, den die Kanzlei einliest.
     *
     * Wird die Summe bei Mollie KLEINER (eine Erstattung wurde zurückgezogen),
     * bleibt alles stehen. Eine Zeile, die schon exportiert sein kann, löscht
     * man nicht still; das gehört von Hand geklärt.
     */
    public static function abgleichen(Order $order, Payment $payment, string $kind, float $insgesamt): ?self
    {
        if ($insgesamt <= 0.0) {
            return null;
        }

        return DB::transaction(function () use ($order, $payment, $kind, $insgesamt) {
            Payment::whereKey($payment->id)->lockForUpdate()->first();

            $schon = (float) static::withoutGlobalScope('team')
                ->where('payment_id', $payment->id)
                ->where('kind', $kind)
                ->sum('amount');

            $neu = round($insgesamt - $schon, 2);

            if ($neu < 0.01) {
                return null;
            }

            return static::create([
                'team_id'    => $order->team_id,
                'order_id'   => $order->id,
                'payment_id' => $payment->id,
                'kind'       => $kind,
                'amount'     => $neu,
                'booked_at'  => now(),
            ]);
        });
    }
}
