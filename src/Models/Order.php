<?php

namespace Platform\Reservation\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Platform\Reservation\Models\Concerns\BelongsToTeam;
use Symfony\Component\Uid\UuidV7;

/**
 * Bestell-Klammer: bündelt eine oder mehrere (Slot-)Buchungen unter EINER
 * Zahlung. Jede Pause bleibt eine eigene Booking (Slot/Raum/Tisch + Positionen);
 * die Order trägt die gemeinsame Zahlung.
 */
class Order extends Model
{
    use BelongsToTeam;

    public const STATUS_PENDING   = 'pending';
    public const STATUS_CONFIRMED = 'confirmed';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_CANCELLATION_REQUESTED = 'cancellation_requested';

    protected $table = 'reservation_orders';

    protected $fillable = [
        'uuid',
        'team_id',
        'event_id',
        'status',
        'cancellation_requested_at',
        'seen_at',
        'first_name',
        'last_name',
        'company',
        'email',
        'phone',
        'billing_street',
        'billing_zip',
        'billing_city',
        'billing_country',
    ];

    protected $casts = [
        'cancellation_requested_at' => 'datetime',
        'seen_at'                   => 'datetime',
    ];

    /**
     * Ungesehene Vorgänge eines Teams – die Zahl, die im Posteingang oben steht
     * und auf der Startseite als Kachel.
     *
     * Am Modell, weil zwei Ansichten sie brauchen. Zweimal geschrieben liefe
     * sie irgendwann auseinander, und dann nennt die Startseite eine andere
     * Zahl als die Seite, auf die sie verweist.
     */
    public static function ungeseheneImPosteingang(int $teamId): int
    {
        return static::query()
            ->where('team_id', $teamId)
            ->whereIn('status', self::INBOX_STATUSES)
            ->whereNull('seen_at')
            ->count();
    }

    /**
     * Zahlungszustände, die „nicht zustande gekommen" bedeuten.
     *
     * An einer Stelle, weil drei Orte danach fragen: inboxType(), der Filter
     * im Posteingang und die Zahl auf der Startseite. Dreimal geschrieben
     * liefen sie auseinander, und dann zeigt der Filter andere Vorgänge, als
     * die Zahl daneben zählt.
     */
    public const ZAHLUNG_GESCHEITERT = ['failed', 'expired', 'canceled'];

    /**
     * Vorgänge, bei denen jemand ENTSCHEIDEN muss.
     *
     * Nicht „ungesehen": Eine Stornierungsanfrage bleibt eine Aufgabe, bis sie
     * freigegeben oder abgelehnt ist – auch wenn sie längst jemand angesehen
     * hat. Vorher zählte die Seitenleiste ungesehene Vorgänge, und ein Klick
     * auf „Alle als gesehen" liess eine offene Entscheidung aus der Zahl
     * verschwinden, ohne dass sie entschieden war.
     */
    public function scopeZuEntscheiden($query)
    {
        return $query->where('status', self::STATUS_CANCELLATION_REQUESTED);
    }

    /**
     * Vorgänge, bei denen die Zahlung nicht zustande kam.
     *
     * Storniert IST hier nicht genug: Eine vom Haus stornierte Bestellung
     * steht genauso da. Erst die Zahlung sagt, ob der Gast nicht durchkam.
     */
    public function scopeZahlungGescheitert($query)
    {
        return $query->where('status', self::STATUS_CANCELLED)
            ->whereHas('payment', fn ($q) => $q->whereIn('status', self::ZAHLUNG_GESCHEITERT));
    }

    /** Für den Posteingang relevante Order-Status. */
    public const INBOX_STATUSES = [
        self::STATUS_CONFIRMED,
        self::STATUS_CANCELLED,
        self::STATUS_CANCELLATION_REQUESTED,
    ];

    /**
     * Vorgangs-Typ im Posteingang: new | cancellation_requested | cancelled |
     * payment_failed.
     */
    public function inboxType(): string
    {
        if ($this->status === self::STATUS_CANCELLATION_REQUESTED) {
            return 'cancellation_requested';
        }

        if ($this->status === self::STATUS_CANCELLED) {
            return in_array($this->payment?->status, self::ZAHLUNG_GESCHEITERT, true)
                ? 'payment_failed'
                : 'cancelled';
        }

        return 'new';
    }

    protected static function booted(): void
    {
        static::creating(function (self $model) {
            if (empty($model->uuid)) {
                $model->uuid = (string) UuidV7::generate();
            }
        });
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(\Platform\Core\Models\Team::class, 'team_id');
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class, 'event_id');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'order_id');
    }

    public function payment(): HasOne
    {
        return $this->hasOne(Payment::class, 'order_id');
    }

    /** Was zu dieser Bestellung zurückgeflossen ist – je Vorgang eine Zeile. */
    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class, 'order_id');
    }

    /** Gesamtbetrag = Summe der eingefrorenen Positionen aller Buchungen. */
    public function getTotalAmountAttribute(): float
    {
        return (float) $this->bookings->sum(fn (Booking $booking) => $booking->total_amount);
    }

    /** Anzeigename: "Vorname Nachname", sonst Firma. */
    public function customerName(): string
    {
        $name = trim(($this->first_name ?? '') . ' ' . ($this->last_name ?? ''));

        return $name !== '' ? $name : (string) ($this->company ?? '');
    }

    /** Rechnungsadresse als Array (oder null, wenn nichts hinterlegt). */
    public function billingAddress(): ?array
    {
        if (! $this->billing_street && ! $this->billing_zip && ! $this->billing_city) {
            return null;
        }

        return [
            'street'  => $this->billing_street,
            'zip'     => $this->billing_zip,
            'city'    => $this->billing_city,
            'country' => $this->billing_country,
        ];
    }

    /** Unternehmensdaten vorhanden (Firma) → Bewirtungsbeleg möglich. */
    public function hasBusinessData(): bool
    {
        return trim((string) $this->company) !== '';
    }

    /** Storno-Frist: X Stunden vor dem Veranstaltungsdatum (null = keine Frist). */
    public function cancellationDeadline(CheckoutSetting $settings): ?\Carbon\Carbon
    {
        $hours = $settings->cancellationDeadlineHours();
        $date  = $this->event?->date;

        if ($hours === null || ! $date) {
            return null;
        }

        return $date->copy()->startOfDay()->subHours($hours);
    }

    /**
     * Darf der Kunde jetzt selbst stornieren? (aktiviert, Status bestätigt,
     * innerhalb der Frist).
     */
    public function isCancellable(CheckoutSetting $settings, ?\Carbon\Carbon $now = null): bool
    {
        if (! $settings->cancellationEnabled() || $this->status !== self::STATUS_CONFIRMED) {
            return false;
        }

        $deadline = $this->cancellationDeadline($settings);

        return $deadline === null || ($now ?? now())->lt($deadline);
    }
}
