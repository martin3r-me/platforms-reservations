<?php

namespace Platform\Reservation\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Platform\Reservation\Models\Booking;
use Platform\Reservation\Models\CheckoutSetting;
use Platform\Reservation\Models\Refund;

/**
 * Buchungsstapel im DATEV-Format (EXTF) aus Buchungen erzeugen.
 *
 * Die Datei besteht aus drei Teilen: einer Kopfzeile mit Berater, Mandant,
 * Wirtschaftsjahr und Zeitraum, einer Zeile mit den Spaltenüberschriften und
 * den Buchungssätzen.
 *
 * WAS HIER NICHT ENTSCHIEDEN WIRD: Kontonummern. Sie kommen aus den
 * Einstellungen, weil sie je Mandant verschieden sind und vom Kontenrahmen
 * abhängen (SKR03 bucht Erlöse auf 8400/8300, SKR04 auf 4400/4300). Im Code
 * wären sie beim ersten weiteren Kunden falsch.
 *
 * Gebucht wird "Geldkonto an Erlöskonto": Der Betrag steht im Soll auf dem
 * Konto, auf dem das Geld eingeht, und im Haben auf dem Erlöskonto. Der
 * Steuersatz steckt bei den üblichen Automatikkonten im Erlöskonto selbst,
 * deshalb bleibt der BU-Schlüssel leer.
 *
 * Brutto, nicht netto: unit_price ist der Bruttopreis, und DATEV erwartet im
 * Buchungsstapel ebenfalls den Bruttobetrag – die Steuer zieht es selbst aus
 * dem Konto. Genau deshalb darf der Steuersatz nicht verlorengehen, und deshalb
 * wird je Steuersatz eine eigene Zeile geschrieben.
 *
 * Nur BEZAHLTE Umsätze: bestätigte und abgeschlossene Buchungen, dieselbe
 * Abgrenzung wie in den Finanzen. Ausstehende oder stornierte Bestellungen
 * gehören nicht in die Buchhaltung.
 *
 * Was ZURÜCKGING, steht als Gegenbuchung dabei – siehe {@see saetze()}. Bis
 * zum 10.12.2026 kannte der Stapel keine Erstattungen: Eine Teilerstattung
 * ging mit dem vollen Betrag hinaus.
 */
class DatevBuchungsstapel
{
    /** Kennung und Versionen laut DATEV-Formatbeschreibung. */
    public const KENNZEICHEN     = 'EXTF';
    public const VERSION         = 700;
    public const KATEGORIE       = 21;              // Buchungsstapel
    public const FORMATNAME      = 'Buchungsstapel';
    public const FORMATVERSION   = 13;

    /** Herkunft: zwei Zeichen, beim Import von DATEV überschrieben. */
    public const HERKUNFT = 'PP';


    /**
     * Die komplette Datei als Zeichenkette.
     *
     * @param  Collection<int, Booking>  $bookings
     */
    public static function bauen(
        Collection $bookings,
        CheckoutSetting $einst,
        CarbonImmutable $von,
        CarbonImmutable $bis,
        ?Collection $rueckfluesse = null,
    ): string {
        $zeilen = [
            self::kopfzeile($einst, $von, $bis),
            self::ueberschriften(),
        ];

        foreach (self::saetze($bookings, $einst, $rueckfluesse) as $satz) {
            $zeilen[] = self::zeile($satz);
        }

        // CRLF und Windows-1252: beides erwartet DATEV so. Umlaute, die dort
        // fehlen, würden den Import sonst zerlegen.
        $text = implode("\r\n", $zeilen) . "\r\n";

        return mb_convert_encoding($text, 'Windows-1252', 'UTF-8');
    }

    /**
     * Buchungssätze aus den Buchungen und den Rückflüssen.
     *
     * Je Steuersatz eine Zeile: Ein Bundle zerfällt beim Bestellen in
     * Bestandteile mit eigenen Sätzen, und 7 % und 19 % gehören auf
     * verschiedene Erlöskonten.
     *
     * RÜCKFLÜSSE (Erstattungen, Rückbelastungen) stehen als eigene Zeilen im
     * Haben des Geldkontos. Der Umsatz selbst bleibt dabei, wie er war: Eine
     * Teilerstattung kürzt nicht die ursprüngliche Zeile, sie bekommt eine
     * Gegenbuchung. Welches Konto, welches Datum und wie auf das Original
     * verwiesen wird, steht in den Einstellungen – das entscheidet die
     * Kanzlei, nicht PausePlus.
     *
     * Der Aufrufer reicht die Rückflüsse herein, die in den Zeitraum gehören
     * ({@see Refund}, mit order.bookings.items). Ohne sie entsteht der Stapel
     * wie bisher.
     *
     * @param  Collection<int, Booking>  $bookings
     * @param  Collection<int, Refund>|null  $rueckfluesse
     * @return array<int, array<string, string>>
     */
    public static function saetze(Collection $bookings, CheckoutSetting $einst, ?Collection $rueckfluesse = null): array
    {
        // Abgrenzung aus den Einstellungen (CheckoutSetting::umsatzStatus) und
        // nicht aus einer eigenen Konstante: Sonst stuende im Stapel eine
        // andere Summe als in den Finanzen, und die Differenz faende erst die
        // Kanzlei.
        $umsatzStatus = $einst->umsatzStatus();

        $relevant = $bookings->filter(fn (Booking $b) => self::originalImStapel($b, $umsatzStatus));

        $tagessummen = $einst->datev_modus === CheckoutSetting::DATEV_TAGESSUMME;

        $roh = [];

        foreach ($relevant as $booking) {
            foreach ($booking->items as $item) {
                $satz    = (float) $item->tax_rate;
                $betrag  = (float) $item->unit_price * (int) $item->quantity;
                $datum   = $booking->date;

                $schluessel = $tagessummen
                    ? $datum->format('Y-m-d') . '|' . $satz
                    : $booking->id . '|' . $satz;

                if (! isset($roh[$schluessel])) {
                    $roh[$schluessel] = [
                        'datum'      => $datum,
                        'satz'       => $satz,
                        'rang'       => 0,
                        'betrag'     => 0.0,
                        'gegenkonto' => self::erloeskonto($einst, $satz),
                        'beleg'      => self::belegOriginal($booking, $tagessummen),
                        'text'       => self::textOriginal($booking, $tagessummen),
                    ];
                }

                $roh[$schluessel]['betrag'] += $betrag;
            }
        }

        foreach (self::rueckflussZeilen($rueckfluesse ?? collect(), $einst, $umsatzStatus, $tagessummen) as $schluessel => $eintrag) {
            $roh['r|' . $schluessel] = $eintrag;
        }

        // Nach Datum und Steuersatz sortieren – so liest es sich in der Kanzlei.
        // Am selben Tag steht der Umsatz vor dem, was davon zurückging.
        uasort($roh, fn ($a, $b) => [$a['datum']->format('Ymd'), $a['rang'], $a['satz']] <=> [$b['datum']->format('Ymd'), $b['rang'], $b['satz']]);

        $saetze = [];

        foreach ($roh as $eintrag) {
            $betrag = round($eintrag['betrag'], 2);

            // Null-Zeilen haben in einem Stapel nichts verloren.
            if (abs($betrag) < 0.005) {
                continue;
            }

            $saetze[] = [
                'umsatz'      => number_format(abs($betrag), 2, ',', ''),
                'soll_haben'  => $betrag >= 0 ? 'S' : 'H',
                'konto'       => (string) $einst->datev_geldkonto,
                'gegenkonto'  => $eintrag['gegenkonto'],
                'belegdatum'  => $eintrag['datum']->format('dm'),
                'belegfeld1'  => mb_substr($eintrag['beleg'], 0, 36),
                'buchungstext'=> mb_substr(self::sauber($eintrag['text']), 0, 60),
                'kost1'       => mb_substr(self::sauber((string) $einst->datev_kostenstelle), 0, 36),
            ];
        }

        return $saetze;
    }

    /**
     * Steht der Umsatz dieser Buchung im Stapel?
     *
     * Der Normalfall ist die Abgrenzung der Finanzen: bestätigt und
     * abgeschlossen. Dazu kommt EIN Fall, den es vorher nicht gab – die
     * Buchung, die erst NACH dem Abend storniert wurde, weil das Geld
     * zurückging (späte Erstattung, Rückbelastung der Bank). Ihr Umsatz stand
     * im Stapel des Veranstaltungsmonats und ist dort gebucht. Fiele er jetzt
     * heraus, fehlte er bei einem erneuten Export, und die Gegenbuchung am Tag
     * der Erstattung stünde ohne Original da. Also bleibt er, und der
     * Rückfluss gleicht ihn aus.
     *
     * Das Storno VOR dem Abend bleibt, wie es war: nichts im Stapel, weder
     * Umsatz noch Gegenbuchung. Dort ist nie etwas gebucht worden.
     *
     * @param  array<int, string>  $umsatzStatus
     * @param  Collection<int, Refund>|null  $rueckfluesse  die der Bestellung
     */
    protected static function originalImStapel(Booking $booking, array $umsatzStatus, ?Collection $rueckfluesse = null): bool
    {
        if (in_array($booking->status, $umsatzStatus, true)) {
            return true;
        }

        if ($booking->status !== Booking::STATUS_CANCELLED || ! $booking->date) {
            return false;
        }

        // Erst hier nachsehen, nur für Stornierte: Der Normalfall oben soll
        // nicht für jede Buchung die Rückflüsse nachladen.
        $rueckfluesse ??= $booking->order?->refunds;

        if (! $rueckfluesse) {
            return false;
        }

        $abend = $booking->date->format('Ymd');

        return $rueckfluesse->contains(fn (Refund $r) => $r->booked_at && $r->booked_at->format('Ymd') > $abend);
    }

    /**
     * Die Gegenbuchungen zu den Rückflüssen.
     *
     * Ein Rückfluss hängt an der BESTELLUNG, der Stapel rechnet je Buchung und
     * Steuersatz. Welche Position gemeint war, weiß bei einer Teilerstattung
     * niemand – Mollie nennt einen Betrag, keinen Artikel. Der Betrag wird
     * deshalb im Verhältnis der Umsätze verteilt; der letzte Anteil nimmt den
     * Rundungsrest, damit die Summe der Zeilen auf den Cent dem entspricht,
     * was zurückging.
     *
     * Ohne Original keine Gegenbuchung: Steht von der Bestellung nichts im
     * Stapel (Storno vor dem Abend), wäre die Zeile ein Minus ohne Plus.
     *
     * @param  Collection<int, Refund>  $rueckfluesse
     * @param  array<int, string>  $umsatzStatus
     * @return array<string, array<string, mixed>>
     */
    protected static function rueckflussZeilen(Collection $rueckfluesse, CheckoutSetting $einst, array $umsatzStatus, bool $tagessummen): array
    {
        $amOriginaltag = $einst->datevErstattungDatum() === CheckoutSetting::DATEV_DATUM_ORIGINAL;
        $verweis       = $einst->datevErstattungVerweis();
        $roh           = [];

        foreach ($rueckfluesse as $rueckfluss) {
            $order = $rueckfluss->order;

            if (! $order || ! $rueckfluss->booked_at) {
                continue;
            }

            $alle = $order->relationLoaded('refunds') ? $order->refunds : $order->refunds()->get();

            // Anteile: je Buchung und Steuersatz, nur von dem, was im Stapel steht.
            $anteile = [];

            foreach ($order->bookings as $booking) {
                if (! self::originalImStapel($booking, $umsatzStatus, $alle)) {
                    continue;
                }

                foreach ($booking->items as $item) {
                    $satz = (float) $item->tax_rate;
                    $k    = $booking->id . '|' . $satz;

                    $anteile[$k] ??= ['booking' => $booking, 'satz' => $satz, 'umsatz' => 0.0];
                    $anteile[$k]['umsatz'] += (float) $item->unit_price * (int) $item->quantity;
                }
            }

            $anteile = array_filter($anteile, fn ($a) => $a['umsatz'] > 0.0);
            $gesamt  = array_sum(array_column($anteile, 'umsatz'));

            if ($gesamt <= 0.0) {
                continue;
            }

            // Getrennt nur, wenn das Haus es so will – sonst ist eine
            // Rückbelastung im Stapel eine Erstattung wie jede andere.
            $rueckbelastung = $rueckfluss->istRueckbelastung() && $einst->datevRueckbelastungGetrennt();
            $wort           = $rueckbelastung ? 'Rückbelastung' : 'Erstattung';
            $kurz           = $rueckbelastung ? 'R' : 'E';

            $betrag  = (float) $rueckfluss->amount;
            $rest    = $betrag;
            $letzter = array_key_last($anteile);

            foreach ($anteile as $k => $anteil) {
                $teil = $k === $letzter ? round($rest, 2) : round($betrag * $anteil['umsatz'] / $gesamt, 2);
                $rest -= $teil;

                $booking = $anteil['booking'];
                $datum   = $amOriginaltag ? $booking->date : $rueckfluss->booked_at;
                $origBeleg = self::belegOriginal($booking, $tagessummen);

                [$beleg, $text] = match ($verweis) {
                    CheckoutSetting::DATEV_VERWEIS_BELEG  => [$origBeleg, $wort . ' ' . self::textOriginal($booking, $tagessummen)],
                    CheckoutSetting::DATEV_VERWEIS_ZUSATZ => [$origBeleg . '-' . $kurz, $wort . ' ' . self::textOriginal($booking, $tagessummen)],
                    // Verweis im Buchungstext: eigene Nummer im Belegfeld, das
                    // Original steht ausgeschrieben im Text. Der Name dahinter
                    // ist Zugabe und darf beim Kürzen auf 60 Zeichen wegfallen –
                    // die Belegnummer nicht, deshalb steht sie vorn.
                    default => [
                        $tagessummen ? $kurz . $datum->format('dmY') : $kurz . $rueckfluss->id,
                        $wort . ' zu Beleg ' . $origBeleg . ' ' . ($tagessummen ? ($booking->event?->name ?? '') : $booking->guest_name),
                    ],
                };

                // Einzeln: je Vorgang, Buchung und Steuersatz eine Zeile.
                // Tagessumme: zusammengefasst wie der Umsatz – je Buchungstag,
                // Originaltag, Steuersatz und Art.
                $schluessel = $tagessummen
                    ? implode('|', [$datum->format('Y-m-d'), $booking->date->format('Y-m-d'), $anteil['satz'], $kurz])
                    : implode('|', [$rueckfluss->id, $booking->id, $anteil['satz']]);

                $roh[$schluessel] ??= [
                    'datum'      => $datum,
                    'satz'       => $anteil['satz'],
                    'rang'       => 1,
                    'betrag'     => 0.0,
                    'gegenkonto' => $einst->datevRueckflussKonto($anteil['satz'], $rueckbelastung),
                    'beleg'      => $beleg,
                    'text'       => $text,
                ];

                // Negativ: Der Stapel macht daraus „Haben" auf dem Geldkonto.
                $roh[$schluessel]['betrag'] -= $teil;
            }
        }

        return $roh;
    }

    /** Belegnummer der Umsatzzeile – auf sie verweist die Gegenbuchung. */
    protected static function belegOriginal(Booking $booking, bool $tagessummen): string
    {
        return $tagessummen ? $booking->date->format('dmY') : (string) $booking->id;
    }

    protected static function textOriginal(Booking $booking, bool $tagessummen): string
    {
        return $tagessummen
            ? trim('PausePlus ' . ($booking->event?->name ?? ''))
            : trim(($booking->event?->name ? $booking->event->name . ' ' : '') . $booking->guest_name);
    }

    /**
     * Erlöskonto zum Steuersatz.
     *
     * Alles unter 10 % gilt als ermäßigt. Absichtlich nicht auf exakt 7,00
     * geprüft: Der ermäßigte Satz war schon einmal ein anderer, und ein Export,
     * der bei einer Gesetzesänderung stumm das falsche Konto nimmt, ist
     * schlimmer als einer, der grob richtig liegt.
     */
    protected static function erloeskonto(CheckoutSetting $einst, float $satz): string
    {
        return (string) ($satz < 10 ? $einst->datev_erloes_7 : $einst->datev_erloes_19);
    }

    /**
     * Kopfzeile (31 Felder).
     */
    protected static function kopfzeile(CheckoutSetting $einst, CarbonImmutable $von, CarbonImmutable $bis): string
    {
        $wj = $einst->datevWirtschaftsjahrBeginn($von);

        $felder = [
            self::t(self::KENNZEICHEN),
            self::VERSION,
            self::KATEGORIE,
            self::t(self::FORMATNAME),
            self::FORMATVERSION,
            CarbonImmutable::now()->format('YmdHis') . '000',
            '',                                   // importiert (leer)
            self::t(self::HERKUNFT),
            self::t('PausePlus'),                 // exportiert von
            '',                                   // importiert von
            (int) $einst->datev_berater,
            (int) $einst->datev_mandant,
            $wj->format('Ymd'),
            (int) ($einst->datev_sachkontenlaenge ?: 4),
            $von->format('Ymd'),
            $bis->format('Ymd'),
            self::t('PausePlus ' . $von->format('m/Y')),
            '',                                   // Diktatkürzel
            1,                                    // Buchungstyp: Finanzbuchführung
            0,                                    // Rechnungslegungszweck
            0,                                    // Festschreibung: nein, die Kanzlei entscheidet
            self::t('EUR'),
            '', '', '', '', '', '', '', '', '',   // reserviert
        ];

        return implode(';', $felder);
    }

    /**
     * Spaltenüberschriften laut Formatbeschreibung.
     *
     * DATEV liest die Datei über die REIHENFOLGE der Felder, nicht über die
     * Namen. Die Kostenstelle ist Feld 37 – deshalb stehen hier jetzt auch die
     * Felder 15 bis 36, obwohl keines davon gefüllt wird. Liesse man sie weg,
     * landete die Kostenstelle in „Beleginfo – Inhalt 8", und ob das auffällt,
     * entscheidet sich erst beim Import in der Kanzlei.
     *
     * Vorher reichten 14 Spalten, weil hinter dem Buchungstext nichts kam.
     *
     * @return array<int, string>
     */
    public static function spalten(): array
    {
        return [
            // 1-14: der Buchungssatz selbst
            'Umsatz (ohne Soll/Haben-Kz)',
            'Soll/Haben-Kennzeichen',
            'WKZ Umsatz',
            'Kurs',
            'Basis-Umsatz',
            'WKZ Basis-Umsatz',
            'Konto',
            'Gegenkonto (ohne BU-Schlüssel)',
            'BU-Schlüssel',
            'Belegdatum',
            'Belegfeld 1',
            'Belegfeld 2',
            'Skonto',
            'Buchungstext',
            // 15-20: Steuerung und Verweise, hier ungenutzt
            'Postensperre',
            'Diverse Adressnummer',
            'Geschäftspartnerbank',
            'Sachverhalt',
            'Zinssperre',
            'Beleglink',
            // 21-36: Beleginfo Art/Inhalt 1-8, hier ungenutzt
            'Beleginfo - Art 1',
            'Beleginfo - Inhalt 1',
            'Beleginfo - Art 2',
            'Beleginfo - Inhalt 2',
            'Beleginfo - Art 3',
            'Beleginfo - Inhalt 3',
            'Beleginfo - Art 4',
            'Beleginfo - Inhalt 4',
            'Beleginfo - Art 5',
            'Beleginfo - Inhalt 5',
            'Beleginfo - Art 6',
            'Beleginfo - Inhalt 6',
            'Beleginfo - Art 7',
            'Beleginfo - Inhalt 7',
            'Beleginfo - Art 8',
            'Beleginfo - Inhalt 8',
            // 37: hier steht die Kostenstelle
            'KOST1 - Kostenstelle',
        ];
    }

    /** Position der Kostenstelle, 1-basiert – für den Test und zum Nachlesen. */
    public const FELD_KOST1 = 37;

    protected static function ueberschriften(): string
    {
        return implode(';', array_map(fn ($n) => self::t($n), self::spalten()));
    }

    /**
     * Ein Buchungssatz als Zeile.
     *
     * Die Zahl der Felder muss zu {@see spalten()} passen – die leeren Felder
     * 15 bis 36 sind kein Füllwerk, sie halten die Kostenstelle auf Platz 37.
     */
    protected static function zeile(array $satz): string
    {
        $felder = [
            self::t($satz['umsatz']),
            self::t($satz['soll_haben']),
            self::t('EUR'),
            '',                       // Kurs
            '',                       // Basis-Umsatz
            '',                       // WKZ Basis-Umsatz
            $satz['konto'],
            $satz['gegenkonto'],
            '',                       // BU-Schlüssel: steckt im Automatikkonto
            $satz['belegdatum'],
            self::t($satz['belegfeld1']),
            '',                       // Belegfeld 2
            '',                       // Skonto
            self::t($satz['buchungstext']),
        ];

        // 15 bis 36 bleiben leer.
        $felder = array_pad($felder, self::FELD_KOST1 - 1, '');

        // 37: Kostenstelle. Ohne gepflegte Kostenstelle ein leeres Feld - der
        // Normalfall fuer jeden Mandanten ohne Kostenrechnung.
        $felder[] = ($satz['kost1'] ?? '') === '' ? '' : self::t($satz['kost1']);

        return implode(';', $felder);
    }

    /** Textfeld in Anführungszeichen, innere Zeichen entschärft. */
    protected static function t(string $wert): string
    {
        return '"' . str_replace('"', "'", $wert) . '"';
    }

    /** Semikolon und Zeilenumbruch haben in einem Feld nichts zu suchen. */
    protected static function sauber(string $wert): string
    {
        return trim(preg_replace('/[;\r\n]+/', ' ', $wert) ?? '');
    }
}
