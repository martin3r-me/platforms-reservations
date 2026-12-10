<?php

namespace Platform\Reservation\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Platform\Reservation\Contracts\MollieCredentialResolver;
use Platform\Reservation\Models\Booking;
use Platform\Reservation\Models\CheckoutSetting;
use Platform\Reservation\Models\Order;
use Platform\Reservation\Models\Payment;
use Platform\Reservation\Models\Refund;
use Platform\Reservation\Services\OrderCancellationService;
use Platform\Reservation\Support\DatevBuchungsstapel;
use Platform\Reservation\Support\MollieCredentials;
use Platform\Reservation\Tests\Concerns\ErzeugtTermine;
use Platform\Reservation\Tests\TestCase;

/**
 * Erstattungen und Rückbelastungen im DATEV-Stapel.
 *
 * Bis zum 10.12.2026 kannte der Stapel sie nicht: Eine Teilerstattung ging
 * mit dem vollen Betrag in die Buchhaltung. Die Antworten der Kanzlei sind
 * Einstellungen; die Vorgaben hier sind die des ersten Hauses – dasselbe
 * Erlöskonto, Tag der Erstattung, Rückbelastung getrennt, Verweis im Text.
 *
 * Der Termin liegt am 01.10.2026 (ErzeugtTermine). Alles „davor" und „danach"
 * bezieht sich auf diesen Tag.
 */
class DatevErstattungTest extends TestCase
{
    use ErzeugtTermine;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->bind(MollieCredentialResolver::class, fn () => new class implements MollieCredentialResolver {
            public function forTeam(int $teamId): ?MollieCredentials
            {
                return null;
            }
        });
    }

    private function einstellungen(array $abweichend = []): CheckoutSetting
    {
        return CheckoutSetting::updateOrCreate(['team_id' => $this->teamId], array_merge([
            'datev_berater'          => '1234567',
            'datev_mandant'          => '12345',
            'datev_sachkontenlaenge' => 6,
            'datev_erloes_7'         => '830000',
            'datev_erloes_19'        => '840000',
            'datev_geldkonto'        => '120000',
            'datev_modus'            => CheckoutSetting::DATEV_EINZEL,
        ], $abweichend))->fresh();
    }

    /**
     * Bezahlte Bestellung: 30 € zu 19 % und 10 € zu 7 %.
     *
     * @return array{0: Order, 1: Payment, 2: Booking}
     */
    private function bezahlteBestellung(): array
    {
        $termin = $this->termin(1);
        $plan   = $this->raum('Saal', [4]);
        $this->haengeRaumAn($termin, $plan);

        $bestellung = $this->bestellung($termin);
        $bestellung->update(['status' => Order::STATUS_CONFIRMED]);

        $buchung = $this->buchung($this->pause($termin, 1), $this->tisch($plan), 2, $bestellung, Booking::STATUS_CONFIRMED);

        $voll = $this->artikel(30.0);
        $erm  = $this->artikel(10.0);
        $erm->update(['tax_rate' => 7]);

        $this->position($buchung, $voll, 1);
        $this->position($buchung, $erm->fresh(), 1);

        $zahlung = Payment::create([
            'order_id'  => $bestellung->id,
            'mollie_id' => 'tr_test_' . $bestellung->id,
            'amount'    => 40.0,
            'status'    => 'paid',
            'paid_at'   => '2026-09-20 10:00:00',
        ]);

        return [$bestellung, $zahlung, $buchung];
    }

    private function rueckfluss(Order $bestellung, Payment $zahlung, float $betrag, string $am, string $art = Refund::KIND_REFUND): Refund
    {
        return Refund::create([
            'team_id'    => $this->teamId,
            'order_id'   => $bestellung->id,
            'payment_id' => $zahlung->id,
            'kind'       => $art,
            'amount'     => $betrag,
            'booked_at'  => $am,
        ]);
    }

    /** Der Stapel, wie ihn die Export-Seite baut: alle Buchungen, alle Rückflüsse. */
    private function saetze(CheckoutSetting $einst): array
    {
        return DatevBuchungsstapel::saetze(
            Booking::with(['items', 'event', 'order.refunds'])->get(),
            $einst,
            Refund::with(['order.refunds', 'order.bookings.items', 'order.bookings.event'])->get(),
        );
    }

    private function haben(array $saetze): Collection
    {
        return collect($saetze)->where('soll_haben', 'H')->values();
    }

    private function betrag(array $satz): float
    {
        return (float) str_replace(',', '.', $satz['umsatz']);
    }

    public function test_eine_teilerstattung_laesst_den_umsatz_stehen_und_bucht_dagegen(): void
    {
        [$bestellung, $zahlung, $buchung] = $this->bezahlteBestellung();
        $this->rueckfluss($bestellung, $zahlung, 8.0, '2026-10-05 12:00:00');

        $saetze = $this->saetze($this->einstellungen());

        // Der Umsatz ist unverändert: 10 € und 30 €.
        $soll = collect($saetze)->where('soll_haben', 'S');
        $this->assertEqualsWithDelta(40.0, $soll->sum(fn ($s) => $this->betrag($s)), 0.001);

        // Dagegen stehen 8 €, verteilt 1:3 auf 7 % und 19 %.
        $haben = $this->haben($saetze);
        $this->assertCount(2, $haben);
        $this->assertEqualsWithDelta(8.0, $haben->sum(fn ($s) => $this->betrag($s)), 0.001);
        $this->assertEqualsWithDelta(2.0, $this->betrag($haben->firstWhere('gegenkonto', '830000')), 0.001);
        $this->assertEqualsWithDelta(6.0, $this->betrag($haben->firstWhere('gegenkonto', '840000')), 0.001);

        // Vorgaben: Geldkonto im Haben, Tag der Erstattung, Verweis im Text.
        $zeile = $haben->firstWhere('gegenkonto', '840000');
        $this->assertSame('120000', $zeile['konto']);
        $this->assertSame('0510', $zeile['belegdatum']);
        $this->assertStringStartsWith('Erstattung zu Beleg ' . $buchung->id, $zeile['buchungstext']);
        $this->assertNotSame((string) $buchung->id, $zeile['belegfeld1']);
    }

    public function test_die_anteile_ergeben_auf_den_cent_den_erstatteten_betrag(): void
    {
        [$bestellung, $zahlung] = $this->bezahlteBestellung();
        // 1:3 von 5,01 € geht nicht glatt auf.
        $this->rueckfluss($bestellung, $zahlung, 5.01, '2026-10-05 12:00:00');

        $haben = $this->haben($this->saetze($this->einstellungen()));

        $this->assertSame('5,01', number_format($haben->sum(fn ($s) => $this->betrag($s)), 2, ',', ''));
    }

    public function test_ein_storno_vor_dem_abend_erzeugt_keine_zeile(): void
    {
        [$bestellung, $zahlung, $buchung] = $this->bezahlteBestellung();
        $buchung->update(['status' => Booking::STATUS_CANCELLED]);
        $this->rueckfluss($bestellung, $zahlung, 40.0, '2026-09-25 09:00:00');

        $this->assertSame([], $this->saetze($this->einstellungen()));
    }

    public function test_nach_dem_abend_bleibt_der_umsatz_und_die_gegenbuchung_gleicht_ihn_aus(): void
    {
        [$bestellung, $zahlung, $buchung] = $this->bezahlteBestellung();
        $buchung->update(['status' => Booking::STATUS_CANCELLED]);
        $this->rueckfluss($bestellung, $zahlung, 40.0, '2026-11-03 09:00:00');

        $saetze = $this->saetze($this->einstellungen());

        $soll  = collect($saetze)->where('soll_haben', 'S')->sum(fn ($s) => $this->betrag($s));
        $haben = $this->haben($saetze)->sum(fn ($s) => $this->betrag($s));

        $this->assertEqualsWithDelta(40.0, $soll, 0.001);
        $this->assertEqualsWithDelta(40.0, $haben, 0.001);
    }

    public function test_eine_rueckbelastung_steht_getrennt_und_auf_wunsch_auf_eigenem_konto(): void
    {
        [$bestellung, $zahlung, $buchung] = $this->bezahlteBestellung();
        $this->rueckfluss($bestellung, $zahlung, 8.0, '2026-10-05 12:00:00', Refund::KIND_CHARGEBACK);

        // Vorgabe: getrennt, aber ohne eigenes Konto – also das Erlöskonto.
        $zeile = $this->haben($this->saetze($this->einstellungen()))->firstWhere('gegenkonto', '840000');
        $this->assertStringStartsWith('Rückbelastung zu Beleg ' . $buchung->id, $zeile['buchungstext']);

        // Mit eigenem Konto.
        $haben = $this->haben($this->saetze($this->einstellungen(['datev_rueckbelastung_19' => '249000'])));
        $this->assertNotNull($haben->firstWhere('gegenkonto', '249000'));
        $this->assertNotNull($haben->firstWhere('gegenkonto', '830000'), '7 % fällt auf das Erlöskonto zurück');

        // Nicht getrennt: eine Erstattung wie jede andere.
        $zeile = $this->haben($this->saetze($this->einstellungen([
            'datev_rueckbelastung_getrennt' => false,
            'datev_rueckbelastung_19'       => '249000',
        ])))->firstWhere('gegenkonto', '840000');
        $this->assertStringStartsWith('Erstattung zu Beleg', $zeile['buchungstext']);
    }

    public function test_konto_datum_und_verweis_folgen_den_einstellungen(): void
    {
        [$bestellung, $zahlung, $buchung] = $this->bezahlteBestellung();
        $this->rueckfluss($bestellung, $zahlung, 8.0, '2026-10-05 12:00:00');

        $haben = $this->haben($this->saetze($this->einstellungen([
            'datev_erstattung_7'       => '870000',
            'datev_erstattung_19'      => '872000',
            'datev_erstattung_datum'   => CheckoutSetting::DATEV_DATUM_ORIGINAL,
            'datev_erstattung_verweis' => CheckoutSetting::DATEV_VERWEIS_ZUSATZ,
        ])));

        $zeile = $haben->firstWhere('gegenkonto', '872000');
        $this->assertNotNull($zeile);
        $this->assertNotNull($haben->firstWhere('gegenkonto', '870000'));
        $this->assertSame('0110', $zeile['belegdatum']);
        $this->assertSame($buchung->id . '-E', $zeile['belegfeld1']);

        $gleich = $this->haben($this->saetze($this->einstellungen([
            'datev_erstattung_verweis' => CheckoutSetting::DATEV_VERWEIS_BELEG,
        ])))->first();
        $this->assertSame((string) $buchung->id, $gleich['belegfeld1']);
    }

    public function test_tagessummen_fassen_die_erstattungen_eines_tages_zusammen(): void
    {
        [$bestellung, $zahlung] = $this->bezahlteBestellung();
        $this->rueckfluss($bestellung, $zahlung, 4.0, '2026-10-05 09:00:00');
        $this->rueckfluss($bestellung, $zahlung, 4.0, '2026-10-05 15:00:00');

        $haben = $this->haben($this->saetze($this->einstellungen(['datev_modus' => CheckoutSetting::DATEV_TAGESSUMME])));

        $this->assertCount(2, $haben, 'je Steuersatz eine Zeile, nicht je Vorgang');
        $this->assertEqualsWithDelta(8.0, $haben->sum(fn ($s) => $this->betrag($s)), 0.001);
        $this->assertStringContainsString('zu Beleg 01102026', $haben->first()['buchungstext']);
    }

    public function test_mollie_meldet_die_summe_festgehalten_wird_der_einzelne_vorgang(): void
    {
        [$bestellung, $zahlung] = $this->bezahlteBestellung();
        $dienst = app(OrderCancellationService::class);

        $dienst->erstattungAusMollie($bestellung, $zahlung, 8.0, 0.0);
        // Derselbe Webhook noch einmal: nichts Neues.
        $dienst->erstattungAusMollie($bestellung->fresh(), $zahlung->fresh(), 8.0, 0.0);
        // Später gehen weitere 5 € zurück – Mollie meldet 13 €.
        $dienst->erstattungAusMollie($bestellung->fresh(), $zahlung->fresh(), 13.0, 0.0);

        $this->assertSame(['8.00', '5.00'], Refund::orderBy('id')->pluck('amount')->all());
    }

    public function test_die_datei_bleibt_bei_37_feldern(): void
    {
        [$bestellung, $zahlung] = $this->bezahlteBestellung();
        $this->rueckfluss($bestellung, $zahlung, 8.0, '2026-10-05 12:00:00');

        $datei = DatevBuchungsstapel::bauen(
            Booking::with(['items', 'event', 'order.refunds'])->get(),
            $this->einstellungen(),
            CarbonImmutable::parse('2026-10-01'),
            CarbonImmutable::parse('2026-10-31'),
            Refund::with(['order.refunds', 'order.bookings.items', 'order.bookings.event'])->get(),
        );

        $zeilen = array_values(array_filter(explode("\r\n", $datei)));

        foreach (array_slice($zeilen, 2) as $zeile) {
            $this->assertCount(DatevBuchungsstapel::FELD_KOST1, str_getcsv($zeile, ';'));
        }

        $this->assertStringContainsString(mb_convert_encoding('Erstattung zu Beleg', 'Windows-1252', 'UTF-8'), $datei);
    }
}
