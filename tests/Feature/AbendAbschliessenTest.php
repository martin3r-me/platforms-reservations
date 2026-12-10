<?php

namespace Platform\Reservation\Tests\Feature;

use Platform\Reservation\Enums\EventStatus;
use Platform\Reservation\Models\Booking;
use Platform\Reservation\Models\Event;
use Platform\Reservation\Tests\Concerns\ErzeugtTermine;
use Platform\Reservation\Tests\TestCase;

/**
 * „Abend abschließen" schließt auch den Shop.
 *
 * Der Abschluss setzte nur die Buchungen um. Der Termin blieb veröffentlicht,
 * und solange die Frist nicht abgelaufen war, bestellten Gäste in einen Abend
 * hinein, den das Haus schon abgeschlossen hatte.
 */
class AbendAbschliessenTest extends TestCase
{
    use ErzeugtTermine;

    public function test_der_abschluss_setzt_den_termin_auf_bestellschluss(): void
    {
        // Frist in der Zukunft: Genau der Fall, in dem die Uhr nicht hilft.
        $termin = $this->termin(1, [
            'date'              => now()->toDateString(),
            'order_deadline_at' => now()->addHours(3),
        ]);
        $this->assertTrue($termin->isOrderable());

        $termin->abendAbschliessen();

        $termin = $termin->fresh();
        $this->assertSame(EventStatus::Closed, $termin->status);
        $this->assertFalse($termin->isOrderable());
    }

    public function test_bestaetigte_werden_abgeschlossen_ausstehende_bleiben(): void
    {
        $termin = $this->termin(1, ['date' => now()->toDateString()]);
        $plan   = $this->raum('Saal', [6, 6]);
        $this->haengeRaumAn($termin, $plan);
        $pause  = $this->pause($termin, 1);

        $bestaetigt = $this->buchung($pause, $this->tisch($plan, 1), 2);
        $ausstehend = $this->buchung($pause, $this->tisch($plan, 2), 2);
        // Am Modell-Ereignis vorbei: Der Wechsel auf „bestätigt" zöge den Bon-Druck.
        Booking::whereKey($bestaetigt->id)->update(['status' => Booking::STATUS_CONFIRMED]);

        $this->assertSame(1, $termin->abendAbschliessen());

        $this->assertSame(Booking::STATUS_COMPLETED, $bestaetigt->fresh()->status);
        $this->assertSame(Booking::STATUS_PENDING, $ausstehend->fresh()->status);
    }

    public function test_ein_abgesagter_termin_bleibt_abgesagt(): void
    {
        $termin = $this->termin(1, ['status' => Event::STATUS_CANCELLED]);

        $termin->abendAbschliessen();

        $this->assertSame(EventStatus::Cancelled, $termin->fresh()->status);
    }
}
