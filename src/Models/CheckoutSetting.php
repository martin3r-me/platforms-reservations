<?php

namespace Platform\Reservation\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Platform\Core\Models\User;
use Platform\Reservation\Models\Concerns\BelongsToTeam;
use Platform\Reservation\Models\Concerns\HasContextImage;
use Platform\Reservation\Models\Concerns\HasTranslations;
use Platform\Reservation\Support\PdfImage;

/**
 * Pro-Team konfigurierbare Checkout-Texte (18+-Hinweis, Rechtstext,
 * Datenschutz-Link). Leere Felder fallen auf sinnvolle Defaults zurück.
 */
class CheckoutSetting extends Model
{
    use BelongsToTeam;
    use HasContextImage;
    use HasTranslations;

    /** Übersetzbare Texte (#522). */
    protected array $translatable = ['age_check_text', 'legal_text'];

    public const DEFAULT_AGE_TEXT = 'Ihre Bestellung enthält alkoholische Getränke. Ich bestätige, dass ich mindestens 18 Jahre alt bin. Das Servicepersonal kann vor Ort einen Altersnachweis verlangen.';
    public const DEFAULT_LEGAL_TEXT = 'Ich habe die Hinweise zu Allergenen und Zusatzstoffen zur Kenntnis genommen und bestelle zahlungspflichtig.';

    // #520/#521 – Modi für konfigurierbare Anmeldefelder.
    public const MODE_REQUIRED = 'required';
    public const MODE_OPTIONAL = 'optional';
    public const MODE_HIDDEN   = 'hidden';
    public const MODES = [self::MODE_REQUIRED, self::MODE_OPTIONAL, self::MODE_HIDDEN];

    /** Konfigurierbare Gast-Kontaktfelder (Name & Personenzahl sind fest Pflicht). */
    public const CONFIGURABLE_FIELDS = ['email', 'phone', 'notes'];

    /** Default-Modus je Feld (#521: E-Mail Pflicht, Rufnummer optional). */
    public const DEFAULT_FIELD_MODES = [
        'email' => self::MODE_REQUIRED,
        'phone' => self::MODE_OPTIONAL,
        'notes' => self::MODE_OPTIONAL,
    ];

    protected $table = 'reservation_checkout_settings';

    protected $fillable = [
        'team_id',
        'age_check_text',
        'legal_text',
        'privacy_url',
        'default_room_release_mode',
        'field_email',
        'field_phone',
        'field_notes',
        'soft_table_capacity',
        'max_group_empty_table',
        'max_guest_count',
        'show_closed_rooms',
        'table_binding',
        'four_eyes_enabled',
        'four_eyes_off_requested_by',
        'four_eyes_off_requested_at',
        'four_eyes_changed_by',
        'four_eyes_changed_with',
        'four_eyes_changed_at',
        'languages',
        'guest_frontend_url',
        'confirmation_channel_id',
        'contact_email',
        'issuer',
        'receipt_logo_context_file_id',
        'receipt_accent_color',
        'receipt_footer_text',
        'cancellation_enabled',
        'cancellation_deadline_hours',
        'cancellation_requires_approval',
        // Neue Auftraege automatisch drucken
        'auto_print_enabled',
        'auto_print_printer_id',
        'auto_print_printer_group_id',
        'datev_berater',
        'datev_mandant',
        'datev_sachkontenlaenge',
        'datev_wj_beginn',
        'datev_erloes_7',
        'datev_erloes_19',
        'datev_geldkonto',
        'datev_kostenstelle',
        'datev_modus',
        'datev_erstattung_7',
        'datev_erstattung_19',
        'datev_erstattung_datum',
        'datev_erstattung_verweis',
        'datev_rueckbelastung_getrennt',
        'datev_rueckbelastung_7',
        'datev_rueckbelastung_19',
        'revenue_includes_no_show',
    ];

    protected $casts = [
        'soft_table_capacity'            => 'boolean',
        'max_group_empty_table'          => 'integer',
        'max_guest_count'                => 'integer',
        'show_closed_rooms'              => 'boolean',
        'four_eyes_enabled'              => 'boolean',
        'four_eyes_off_requested_at'     => 'datetime',
        'four_eyes_changed_at'           => 'datetime',
        'languages'                      => 'array',
        'cancellation_enabled'           => 'boolean',
        'cancellation_deadline_hours'    => 'integer',
        'cancellation_requires_approval' => 'boolean',
        'issuer'                         => 'array',
        'auto_print_enabled'             => 'boolean',
        'auto_print_printer_id'          => 'integer',
        'auto_print_printer_group_id'    => 'integer',
        'datev_sachkontenlaenge'         => 'integer',
        'datev_rueckbelastung_getrennt'  => 'boolean',
        'revenue_includes_no_show'       => 'boolean',
    ];

    /** Felder der Aussteller-/Rechnungsangaben. */
    public const ISSUER_FIELDS = [
        'name', 'street', 'zip', 'city', 'country',
        'vat_id', 'tax_number', 'register_court', 'register_number', 'managing_directors',
        'email', 'phone', 'fax', 'website',
    ];

    public function team(): BelongsTo
    {
        return $this->belongsTo(\Platform\Core\Models\Team::class, 'team_id');
    }

    /**
     * Buchungsstatus, die als Umsatz gelten.
     *
     * Die eine Wahrheit für Finanzen, Artikel-Auswertung, Startseite und den
     * DATEV-Stapel. Stünde die Liste an vier Stellen, liefe sie beim nächsten
     * Wunsch auseinander – und niemand fände heraus, welche der vier Zahlen
     * die richtige ist.
     *
     * Ausstehend gehört nicht dazu: bestellt, aber nicht bezahlt und nicht
     * bestätigt. Storniert ebenso wenig – dort ist Geld zurückgeflossen.
     *
     * No-Show hängt an der Einstellung: Wer im Shop bezahlt hat und dann nicht
     * kommt, bekommt meist nichts zurück; das Geld liegt auf dem Konto und
     * fehlte bisher in Umsatz und Buchhaltung. Wer immer erstattet oder erst
     * vor Ort kassiert, hat dagegen keine Einnahme.
     *
     * @return array<int, string>
     */
    public function umsatzStatus(): array
    {
        $status = [Booking::STATUS_CONFIRMED, Booking::STATUS_COMPLETED];

        if ($this->revenue_includes_no_show) {
            $status[] = Booking::STATUS_NO_SHOW;
        }

        return $status;
    }

    /**
     * Bestehende Einstellung oder ein neues (ungespeichertes) Objekt mit Defaults.
     * Ohne Team-Global-Scope, damit die Auflösung auch in nicht-Web-Kontexten
     * (Gast-API/MCP, in denen Auth::user()->currentTeam abweicht) korrekt bleibt.
     */
    public static function forTeam(int $teamId): self
    {
        return static::withoutGlobalScope('team')->firstOrNew(['team_id' => $teamId]);
    }

    /* ---------------------------------------------------------------------
     | Vier-Augen-Prinzip bei der Artikelfreigabe
     |
     | Der Schalter ist die Kontrolle selbst – wer ihn allein umlegen kann, hat
     | die Kontrolle nicht. Deshalb ist nur EINE Richtung geschützt: Abschalten
     | braucht zwei verschiedene Personen, Einschalten wirkt sofort. Strenger
     | werden darf jeder allein, lockerer werden niemand.
     --------------------------------------------------------------------- */

    /** Wer das Abschalten beantragt hat (solange der Antrag offen ist). */
    public function offRequestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'four_eyes_off_requested_by');
    }

    /** Wer den letzten Wechsel vollzogen hat. */
    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'four_eyes_changed_by');
    }

    /** Wer ihn beantragt hatte (nur beim Abschalten gesetzt). */
    public function changedWith(): BelongsTo
    {
        return $this->belongsTo(User::class, 'four_eyes_changed_with');
    }

    /** Gilt die Freigabepflicht gerade? Default ist an – wer nichts einstellt, ist streng. */
    public function fourEyesRequired(): bool
    {
        // null heisst „nie eingestellt" (ein Team ohne eigene Zeile, forTeam()
        // liefert dann ein frisches Objekt). Das galt bis zum 04.09.2026 als
        // AN und war die eigentliche Falle: Einschalten darf jeder allein,
        // Abschalten braucht zwei Menschen - wer allein pflegt, kam nie wieder
        // heraus aus einer Pflicht, die er sich nie ausgesucht hatte.
        return (bool) $this->four_eyes_enabled;
    }

    /** Wartet ein Abschalten auf den zweiten Menschen? */
    public function fourEyesOffPending(): bool
    {
        return $this->fourEyesRequired() && $this->four_eyes_off_requested_by !== null;
    }

    /**
     * Schritt 1: Abschalten beantragen. Wirkt noch nichts – die Pflicht gilt
     * unverändert weiter, bis jemand anderes bestätigt.
     */
    public function requestFourEyesOff(User $user): void
    {
        if (!$this->fourEyesRequired()) {
            return;
        }

        $this->forceFill([
            'four_eyes_off_requested_by' => $user->id,
            'four_eyes_off_requested_at' => now(),
        ])->save();
    }

    /** Antrag zurückziehen – darf jeder, es führt zurück zum strengeren Zustand. */
    public function withdrawFourEyesOff(): void
    {
        $this->forceFill([
            'four_eyes_off_requested_by' => null,
            'four_eyes_off_requested_at' => null,
        ])->save();
    }

    /**
     * Schritt 2: Bestätigen – nur durch jemand anderen als den Antragsteller.
     *
     * @return bool false, wenn kein Antrag offen ist oder derselbe Mensch bestätigt
     */
    public function confirmFourEyesOff(User $user): bool
    {
        if (!$this->fourEyesOffPending()) {
            return false;
        }

        if ((int) $this->four_eyes_off_requested_by === (int) $user->id) {
            return false;
        }

        $this->forceFill([
            'four_eyes_enabled'          => false,
            // Beide Beteiligten bleiben stehen: in den Einstellungen soll lesbar
            // sein, wer die Pflicht gelockert hat.
            'four_eyes_changed_with'     => $this->four_eyes_off_requested_by,
            'four_eyes_changed_by'       => $user->id,
            'four_eyes_changed_at'       => now(),
            'four_eyes_off_requested_by' => null,
            'four_eyes_off_requested_at' => null,
        ])->save();

        return true;
    }

    /** Wieder einschalten: sofort, allein, ohne Rückfrage. Strenger ist nie heikel. */
    public function enableFourEyes(User $user): void
    {
        $this->forceFill([
            'four_eyes_enabled'          => true,
            'four_eyes_changed_by'       => $user->id,
            'four_eyes_changed_with'     => null,
            'four_eyes_changed_at'       => now(),
            'four_eyes_off_requested_by' => null,
            'four_eyes_off_requested_at' => null,
        ])->save();
    }

    /**
     * Modus eines Anmeldefelds (required|optional|hidden). Nicht konfigurierbare
     * Felder (name, count) sind immer Pflicht.
     */
    public function fieldMode(string $field): string
    {
        if (! in_array($field, self::CONFIGURABLE_FIELDS, true)) {
            return self::MODE_REQUIRED;
        }

        $mode = $this->{'field_' . $field} ?? null;

        return in_array($mode, self::MODES, true)
            ? $mode
            : (self::DEFAULT_FIELD_MODES[$field] ?? self::MODE_OPTIONAL);
    }

    public function fieldIsHidden(string $field): bool
    {
        return $this->fieldMode($field) === self::MODE_HIDDEN;
    }

    public function fieldIsRequired(string $field): bool
    {
        return $this->fieldMode($field) === self::MODE_REQUIRED;
    }

    public function fieldIsVisible(string $field): bool
    {
        return ! $this->fieldIsHidden($field);
    }

    /**
     * Baut die Validierungsregel für ein Gastfeld: Präfix required/nullable je
     * nach Modus, plus feldspezifische Zusatzregeln. Ausgeblendete Felder werden
     * ignoriert (nullable, ohne Formatprüfung).
     *
     * @param  array<int,string>  $extra
     * @return array<int,string>
     */
    public function guestFieldRule(string $field, array $extra = []): array
    {
        return match ($this->fieldMode($field)) {
            self::MODE_REQUIRED => array_merge([self::MODE_REQUIRED], $extra),
            self::MODE_HIDDEN   => ['nullable'],
            default             => array_merge(['nullable'], $extra),
        };
    }

    /** @return array<string,string> Feld => Modus (für Views/JSON). */
    public function guestFieldModes(): array
    {
        $modes = [];
        foreach (self::CONFIGURABLE_FIELDS as $field) {
            $modes[$field] = $this->fieldMode($field);
        }

        return $modes;
    }

    public function ageText(): string
    {
        return trim((string) $this->age_check_text) ?: self::DEFAULT_AGE_TEXT;
    }

    public function legalText(): string
    {
        return trim((string) $this->legal_text) ?: self::DEFAULT_LEGAL_TEXT;
    }

    /** Weiche Tisch-Kapazität: Großgruppen dürfen leere Tische überbelegen. */
    public function softTableCapacity(): bool
    {
        return (bool) $this->soft_table_capacity;
    }

    /** Max. Gruppengröße auf einem leeren Tisch (null = unbegrenzt). */
    public function maxGroupEmptyTable(): ?int
    {
        return $this->max_group_empty_table !== null ? (int) $this->max_group_empty_table : null;
    }

    /** Vorgabe des Teams: die größte Gruppe, die ein Gast buchen kann. */
    public const MAX_GUEST_COUNT_FALLBACK = 20;

    /**
     * Sieht der Gast Räume, die noch nicht freigegeben sind?
     *
     * true (Vorgabe): gesperrt mit Begründung – „öffnet, sobald … voll ist".
     * false: der Raum taucht im Shop gar nicht auf, bis er dran ist.
     *
     * Alte Zeilen ohne Wert gelten als true, damit sich nichts still ändert.
     */
    public function showClosedRooms(): bool
    {
        return (bool) ($this->show_closed_rooms ?? true);
    }

    /**
     * Vorgabe des Teams: Wem gehört ein Tisch bei mehreren Pausen?
     *
     * 'event' – dem Gast den ganzen Abend. 'slot' – je Pause neu vergeben.
     * Siehe Event::tableBinding(); dort steht auch, warum die Frage bei einem
     * Termin mit nur einer Pause keine ist.
     *
     * Alte Zeilen ohne Wert gelten als 'event', damit die strengere Lesart gilt,
     * solange niemand das Gegenteil gesagt hat.
     */
    public function tableBinding(): string
    {
        return $this->table_binding === Event::BINDING_SLOT
            ? Event::BINDING_SLOT
            : Event::BINDING_EVENT;
    }

    /**
     * Größte buchbare Gruppe.
     *
     * NICHT zu verwechseln mit maxGroupEmptyTable(): Das ist die weiche
     * Tisch-Kapazität und sagt, wie viele Personen einen LEEREN Tisch über
     * seine Platzzahl hinaus belegen dürfen. Diese Zahl hier sagt, wie groß
     * eine Gruppe überhaupt sein darf – unabhängig davon, wo sie sitzt.
     */
    public function maxGuestCount(): int
    {
        $wert = (int) ($this->max_guest_count ?? 0);

        return $wert > 0 ? $wert : self::MAX_GUEST_COUNT_FALLBACK;
    }

    /**
     * Angebotene Sprachen (locale-Codes). Basis-/Default-Sprache DE ist immer
     * enthalten und steht an erster Stelle.
     *
     * @return array<int,string>
     */
    public function languages(): array
    {
        $list = collect(is_array($this->languages) ? $this->languages : [])
            ->map(fn ($l) => strtolower(trim((string) $l)))
            ->filter()
            ->reject(fn ($l) => $l === Translation::DEFAULT_LOCALE)
            ->unique()
            ->values()
            ->all();

        return array_merge([Translation::DEFAULT_LOCALE], $list);
    }

    /** Selbst-Storno durch den Kunden aktiviert? */
    public function cancellationEnabled(): bool
    {
        return (bool) $this->cancellation_enabled;
    }

    /** Storno-Frist in Stunden vor dem Veranstaltungsdatum (null = keine Frist). */
    public function cancellationDeadlineHours(): ?int
    {
        return $this->cancellation_deadline_hours !== null ? (int) $this->cancellation_deadline_hours : null;
    }

    /** Storno erst nach Freigabe durch das Team? */
    public function cancellationRequiresApproval(): bool
    {
        return (bool) $this->cancellation_requires_approval;
    }

    /** Farbe, die bisher in den Vorlagen fest verdrahtet war. */
    public const DEFAULT_ACCENT = '#285567';

    /** Das Logo hängt an einer eigenen Spalte, nicht an image_context_file_id. */
    protected function contextImageColumn(): string
    {
        return 'receipt_logo_context_file_id';
    }

    /** Akzentfarbe mit Rückfall auf den bisherigen Ton. */
    public function accentColor(): string
    {
        $color = trim((string) $this->receipt_accent_color);

        return preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? $color : self::DEFAULT_ACCENT;
    }

    /**
     * Branding-Bündel für die Beleg-Vorlagen. An einer Stelle zusammengestellt,
     * damit Controller und Vorschau dieselben Werte nutzen.
     *
     * @return array{logo: ?string, accent: string, footer: ?string}
     */
    public function receiptBranding(): array
    {
        return [
            'logo'   => PdfImage::dataUri($this->imageFile),
            'accent' => $this->accentColor(),
            'footer' => trim((string) $this->receipt_footer_text) ?: null,
        ];
    }

    /**
     * Aussteller-/Rechnungsangaben (normalisiert, alle Felder vorhanden).
     *
     * @return array<string,?string>
     */
    public function issuer(): array
    {
        $data = is_array($this->issuer) ? $this->issuer : [];
        $out  = [];

        foreach (self::ISSUER_FIELDS as $field) {
            $value      = isset($data[$field]) ? trim((string) $data[$field]) : '';
            $out[$field] = $value !== '' ? $value : null;
        }

        return $out;
    }

    /** Sind Aussteller-Daten hinterlegt (mindestens Firmenname)? */
    public function hasIssuer(): bool
    {
        return $this->issuer()['name'] !== null;
    }

    /** CRM-Comms-Channel-ID für Bestellbestätigungen (null = kein Versand). */
    public function confirmationChannelId(): ?int
    {
        return $this->confirmation_channel_id !== null ? (int) $this->confirmation_channel_id : null;
    }

    /**
     * Die Adresse, unter der der Gast das Haus erreicht.
     *
     * Steht in jeder Gast-Mail. Ohne eigenen Eintrag gilt die E-Mail aus den
     * Rechnungsangaben: Sie ist bereits hinterlegt, gehoert demselben Haus und
     * ist allemal besser als gar keine Adresse. Ist auch die leer, kommt null
     * zurueck - dann verspricht die Mail lieber nichts, als den Gast an ein
     * Postfach zu schicken, das niemand liest.
     */
    public function kontaktEmail(): ?string
    {
        return trim((string) $this->contact_email) ?: $this->issuer()['email'];
    }

    /** Basis-URL des Shop-Frontends (Allowlist-Origin für Zahlungs-Rücksprung). */
    public function guestFrontendUrl(): ?string
    {
        return trim((string) $this->guest_frontend_url) ?: null;
    }

    /**
     * Prüft, ob eine redirect_url erlaubt ist: gleicher Origin (Schema+Host+Port)
     * wie die gepflegte Frontend-Basis-URL. Ohne Basis-URL ist nichts erlaubt.
     */
    public function isAllowedRedirect(string $url): bool
    {
        $base = $this->guestFrontendUrl();

        if (! $base) {
            return false;
        }

        $u = parse_url($url);
        $b = parse_url($base);

        if (! is_array($u) || ! is_array($b) || empty($u['host']) || empty($b['host'])) {
            return false;
        }

        return strcasecmp($u['scheme'] ?? '', $b['scheme'] ?? '') === 0
            && strcasecmp($u['host'], $b['host']) === 0
            && ($u['port'] ?? null) === ($b['port'] ?? null);
    }

    /** Standard-Raumfreigabe für neue Termine (parallel|sequential). */
    public function defaultRoomReleaseMode(): string
    {
        return in_array($this->default_room_release_mode, ['parallel', 'sequential'], true)
            ? $this->default_room_release_mode
            : 'parallel';
    }

    /**
     * Ist der automatische Druck einsatzbereit?
     *
     * Der Schalter allein genügt nicht – ohne Ziel ginge der Auftrag ins Leere.
     */
    public function autoPrintReady(): bool
    {
        return (bool) $this->auto_print_enabled
            && ($this->auto_print_printer_id || $this->auto_print_printer_group_id);
    }

    /** Ein Satz je Buchung – oder eine Summe je Tag und Steuersatz? */
    public const DATEV_EINZEL     = 'einzel';
    public const DATEV_TAGESSUMME = 'tagessumme';

    /*
     * Erstattungen im Stapel. Vier Fragen, die jede Kanzlei für sich
     * beantwortet – deshalb Einstellungen und keine Konstanten. Die Vorgaben
     * sind die Antworten des ersten Hauses.
     */

    /** Welches Datum trägt die Gegenbuchung? */
    public const DATEV_DATUM_ERSTATTUNG = 'erstattung';  // der Tag, an dem das Geld zurückging
    public const DATEV_DATUM_ORIGINAL   = 'original';    // der Tag der ursprünglichen Buchung

    /** Wie verweist die Gegenbuchung auf das Original? */
    public const DATEV_VERWEIS_TEXT   = 'text';          // eigene Belegnummer, Verweis im Buchungstext
    public const DATEV_VERWEIS_BELEG  = 'beleg';         // dieselbe Belegnummer wie das Original
    public const DATEV_VERWEIS_ZUSATZ = 'beleg_zusatz';  // Belegnummer des Originals mit Zusatz

    public function datevErstattungDatum(): string
    {
        return $this->datev_erstattung_datum === self::DATEV_DATUM_ORIGINAL
            ? self::DATEV_DATUM_ORIGINAL
            : self::DATEV_DATUM_ERSTATTUNG;
    }

    public function datevErstattungVerweis(): string
    {
        return in_array($this->datev_erstattung_verweis, [self::DATEV_VERWEIS_BELEG, self::DATEV_VERWEIS_ZUSATZ], true)
            ? $this->datev_erstattung_verweis
            : self::DATEV_VERWEIS_TEXT;
    }

    /**
     * Rückbelastungen getrennt ausweisen?
     *
     * Ein Satz ohne Wert (nie gespeichert) gilt als „ja" – das ist die
     * Vorgabe der Spalte, und ein frisches Objekt aus forTeam() soll sich
     * nicht anders verhalten als ein gespeichertes.
     */
    public function datevRueckbelastungGetrennt(): bool
    {
        return $this->datev_rueckbelastung_getrennt ?? true;
    }

    /**
     * Konto, das bei einem Rückfluss gegen das Geldkonto steht.
     *
     * Eine Kette von Rückfällen, damit niemand vier Felder füllen muss, der
     * nur eine Antwort hat: Rückbelastung → Erstattung → Erlöskonto. Wer
     * nichts einträgt, mindert schlicht den Erlös.
     */
    public function datevRueckflussKonto(float $steuersatz, bool $rueckbelastung): string
    {
        $ermaessigt = $steuersatz < 10;

        $erloes     = $ermaessigt ? $this->datev_erloes_7 : $this->datev_erloes_19;
        $erstattung = $ermaessigt ? $this->datev_erstattung_7 : $this->datev_erstattung_19;
        $rueck      = $ermaessigt ? $this->datev_rueckbelastung_7 : $this->datev_rueckbelastung_19;

        $kette = $rueckbelastung ? [$rueck, $erstattung, $erloes] : [$erstattung, $erloes];

        foreach ($kette as $konto) {
            if (filled($konto)) {
                return (string) $konto;
            }
        }

        return '';
    }

    /**
     * Welche Angaben für den DATEV-Export noch fehlen.
     *
     * Als Liste sprechender Namen statt eines Ja/Nein: Ein Export, der ohne
     * Begründung nicht geht, schickt Leute suchen.
     *
     * @return array<int, string>
     */
    public function datevMissing(): array
    {
        $pflicht = [
            'datev_berater'    => 'Beraternummer',
            'datev_mandant'    => 'Mandantennummer',
            'datev_erloes_7'   => 'Erlöskonto 7 %',
            'datev_erloes_19'  => 'Erlöskonto 19 %',
            'datev_geldkonto'  => 'Gegenkonto (Zahlungseingang)',
        ];

        $fehlt = [];

        foreach ($pflicht as $feld => $name) {
            if (blank($this->{$feld})) {
                $fehlt[] = $name;
            }
        }

        return $fehlt;
    }

    public function datevReady(): bool
    {
        return $this->datevMissing() === [];
    }

    /** Zulaessige Sachkontenlaengen laut DATEV-Formatbeschreibung. */
    public const DATEV_SACHKONTENLAENGEN = [4, 5, 6, 7, 8];

    /**
     * Konten, deren Stellenzahl nicht zur eingestellten Sachkontenlänge passt.
     *
     * Die Länge steht im Kopf der Datei und sagt DATEV, wie die Kontonummern
     * zu lesen sind. Steht dort 6 und im Feld „8400", liest DATEV das als ein
     * anderes Konto – oder weist den Stapel zurück. Beides merkt erst die
     * Kanzlei, und dann ist der Monat schon gebucht.
     *
     * Bewusst nur ein Hinweis und keine Sperre: Welche Konten gültig sind,
     * weiß der Kontenrahmen, nicht wir. Ein Export, der wegen unserer Annahme
     * nicht läuft, wäre schlimmer als eine Warnung, die jemand kennt und
     * übergeht.
     *
     * Statisch und mit uebergebenen Werten, damit auch das Formular fragen
     * kann, bevor gespeichert ist - der Hinweis soll beim Tippen stimmen.
     *
     * @param  array<string, ?string>  $konten  Feldname => Kontonummer
     * @return array<int, string> sprechende Feldnamen
     */
    public static function datevKontenlaengeAbweichung(int $laenge, array $konten): array
    {
        $abweichend = [];

        foreach ($konten as $name => $wert) {
            $wert = trim((string) $wert);

            // Leere Felder meldet datevMissing(), nicht diese Prüfung - zwei
            // Meldungen fuer denselben Mangel sind eine zu viel.
            if ($wert === '') {
                continue;
            }

            if (mb_strlen($wert) !== $laenge) {
                $abweichend[] = $name;
            }
        }

        return $abweichend;
    }

    /**
     * Beginn des Wirtschaftsjahres, das den genannten Tag enthält.
     *
     * Gespeichert ist nur Tag und Monat. Liegt der Stichtag davor, gehört er
     * noch ins Wirtschaftsjahr, das im Vorjahr begonnen hat – bei einem
     * Geschäftsjahr ab Juli ist der Januar genau dieser Fall.
     */
    public function datevWirtschaftsjahrBeginn(\DateTimeInterface $stichtag): \Carbon\CarbonImmutable
    {
        [$monat, $tag] = array_pad(explode('-', (string) ($this->datev_wj_beginn ?: '01-01')), 2, '01');

        $beginn = \Carbon\CarbonImmutable::create(
            (int) $stichtag->format('Y'),
            max(1, min(12, (int) $monat)),
            max(1, min(31, (int) $tag)),
        );

        return $beginn->greaterThan($stichtag) ? $beginn->subYear() : $beginn;
    }
}
