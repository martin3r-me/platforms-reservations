{{-- DATEV: Angaben fuer den Buchungsstapel. Sie stehen hier und nicht im Code,
     weil Kontonummern je Mandant verschieden sind und vom Kontenrahmen
     abhaengen – SKR03 bucht Erloese auf 8400/8300, SKR04 auf 4400/4300. --}}
<x-nx-card flush>
    <div class="flex items-center gap-2 border-b border-[color:var(--nx-line)] px-4 py-3">
        @svg('heroicon-o-calculator', 'w-4 h-4 text-[color:var(--nx-muted)]')
        <h2 class="m-0 text-xs font-semibold text-[color:var(--nx-text)]">DATEV-Export</h2>
        <span class="ml-auto text-[11px] text-[color:var(--nx-muted)]">für den Buchungsstapel im Export</span>
    </div>
    <div class="space-y-4 p-5">
        <p class="m-0 text-[11px] text-[color:var(--nx-muted)]">
            Die Angaben kommen aus der Kanzlei. Ohne sie bleibt das Format „DATEV" im Export gesperrt.
        </p>

        <div class="grid gap-4 sm:grid-cols-2">
            <x-nx-input-text name="datevBerater" label="Beraternummer" wire:model="datevBerater" placeholder="z.B. 1234567" />
            <x-nx-input-text name="datevMandant" label="Mandantennummer" wire:model="datevMandant" placeholder="z.B. 12345" />
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <x-nx-input-select
                name="datevSachkontenlaenge"
                label="Sachkontenlänge"
                :options="collect(\Platform\Reservation\Models\CheckoutSetting::DATEV_SACHKONTENLAENGEN)
                    ->map(fn ($n) => ['value' => $n, 'label' => $n . '-stellig'])->all()"
                wire:model="datevSachkontenlaenge"
            />
            {{-- Auswahl statt Textfeld: Ein Wirtschaftsjahr beginnt am
                 Monatsersten, und damit ist die Frage nach dem Format weg.
                 Das Jahr steht bewusst nicht dabei – es ergibt sich beim
                 Export aus dem Zeitraum. --}}
            <x-nx-input-select
                name="datevWjBeginn"
                label="Beginn Wirtschaftsjahr"
                :options="collect(range(1, 12))->map(fn ($m) => [
                    'value' => str_pad((string) $m, 2, '0', STR_PAD_LEFT) . '-01',
                    'label' => '1. ' . \Illuminate\Support\Carbon::create(2000, $m, 1)->locale('de')->isoFormat('MMMM'),
                ])->all()"
                wire:model="datevWjBeginn"
            />
        </div>

        <div class="grid gap-4 sm:grid-cols-3">
            <x-nx-input-text name="datevErloes7" label="Erlöskonto 7 %" wire:model="datevErloes7" placeholder="8300" />
            <x-nx-input-text name="datevErloes19" label="Erlöskonto 19 %" wire:model="datevErloes19" placeholder="8400" />
            <x-nx-input-text name="datevGeldkonto" label="Gegenkonto (Zahlungseingang)" wire:model="datevGeldkonto" placeholder="1200" />
        </div>

        {{-- Die Laenge steht im Kopf der Datei und sagt DATEV, wie die
             Kontonummern zu lesen sind. Steht dort 6 und im Feld "8400", liest
             DATEV ein anderes Konto - oder weist den Stapel zurueck. Beides
             merkt erst die Kanzlei, und dann ist der Monat gebucht. Hinweis
             und keine Sperre: Welche Konten gueltig sind, weiss der
             Kontenrahmen, nicht wir. --}}
        @php $laengeKrumm = $this->datevKontenHinweis(); @endphp
        @if ($laengeKrumm !== [])
            <x-nx-callout variant="warning">
                {{ count($laengeKrumm) === 1 ? 'Dieses Konto hat' : 'Diese Konten haben' }}
                nicht {{ $this->datevSachkontenlaenge }} Stellen:
                {{ implode(', ', $laengeKrumm) }}.
                Die Sachkontenlänge steht im Kopf der Datei – passt sie nicht zu den Konten,
                bucht DATEV auf ein anderes Konto oder weist den Stapel zurück.
            </x-nx-callout>
        @endif

        {{-- Eine fuers ganze Haus. Kommt je Raum oder Veranstaltung einmal
             eine eigene dazu, ist der Weg von hier aus kurz. --}}
        <x-nx-input-text
            name="datevKostenstelle"
            label="Kostenstelle (KOST1)"
            wire:model="datevKostenstelle"
            placeholder="z.B. 1000 – leer lassen, wenn ohne Kostenrechnung gebucht wird"
        />

        <x-nx-input-select
            name="datevModus"
            label="Buchungsweise"
            :options="[
                ['value' => 'einzel', 'label' => 'Je Bestellung einzeln'],
                ['value' => 'tagessumme', 'label' => 'Tagessumme je Steuersatz'],
            ]"
            wire:model="datevModus"
        />
        <p class="m-0 text-[11px] text-[color:var(--nx-muted)]">
            An einem Veranstaltungsabend kommen schnell hunderte Bestellungen zusammen – viele Kanzleien
            wollen dann eine Summe pro Tag mit dem Veranstaltungsnamen als Buchungstext.
        </p>

        {{-- Erstattungen. Vier Fragen, die jede Kanzlei anders beantwortet –
             deshalb Einstellungen. Die Vorgaben sind die haeufigste Antwort:
             Erloes mindern, am Tag der Erstattung, Verweis im Text. --}}
        <div class="space-y-4 border-t border-[color:var(--nx-line)] pt-4">
            <div>
                <h3 class="m-0 text-xs font-semibold text-[color:var(--nx-text)]">Erstattungen und Rückbelastungen</h3>
                <p class="m-0 mt-1 text-[11px] text-[color:var(--nx-muted)]">
                    Geht Geld zurück, bekommt der Stapel eine Gegenbuchung – der ursprüngliche Umsatz bleibt stehen.
                    Wie sie aussieht, legt die Kanzlei fest. Ein Storno vor dem Veranstaltungstag erzeugt keine Zeile:
                    Dort ist nie ein Umsatz gebucht worden.
                </p>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <x-nx-input-text name="datevErstattung7" label="Konto für Erstattungen 7 %" wire:model="datevErstattung7" placeholder="leer = Erlöskonto 7 %" />
                <x-nx-input-text name="datevErstattung19" label="Konto für Erstattungen 19 %" wire:model="datevErstattung19" placeholder="leer = Erlöskonto 19 %" />
            </div>
            <p class="m-0 text-[11px] text-[color:var(--nx-muted)]">
                Leer lassen, wenn die Erstattung den Erlös auf demselben Konto mindern soll. Eigene Konten nur
                eintragen, wenn die Kanzlei Erlösschmälerungen getrennt führt.
            </p>

            <div class="grid gap-4 sm:grid-cols-2">
                <x-nx-input-select
                    name="datevErstattungDatum"
                    label="Belegdatum der Gegenbuchung"
                    :options="[
                        ['value' => 'erstattung', 'label' => 'Tag der Erstattung'],
                        ['value' => 'original', 'label' => 'Tag der ursprünglichen Buchung'],
                    ]"
                    wire:model="datevErstattungDatum"
                />
                <x-nx-input-select
                    name="datevErstattungVerweis"
                    label="Verweis auf die ursprüngliche Buchung"
                    :options="[
                        ['value' => 'text', 'label' => 'Im Buchungstext („Erstattung zu Beleg 123“)'],
                        ['value' => 'beleg', 'label' => 'Gleiche Belegnummer'],
                        ['value' => 'beleg_zusatz', 'label' => 'Belegnummer mit Zusatz („123-E“)'],
                    ]"
                    wire:model="datevErstattungVerweis"
                />
            </div>

            <label class="flex cursor-pointer items-start gap-2">
                <input wire:model.live="datevRueckbelastungGetrennt" type="checkbox" class="mt-0.5 rounded-[4px] accent-[var(--nx-accent)]" />
                <span>
                    <span class="block text-sm text-[color:var(--nx-text)]">Rückbelastungen der Bank getrennt ausweisen</span>
                    <span class="block text-[11px] text-[color:var(--nx-muted)]">
                        Eigene Zeile mit dem Text „Rückbelastung“ statt „Erstattung“. Ohne Haken stehen beide gleich im Stapel.
                    </span>
                </span>
            </label>

            @if ($datevRueckbelastungGetrennt)
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-nx-input-text name="datevRueckbelastung7" label="Konto für Rückbelastungen 7 %" wire:model="datevRueckbelastung7" placeholder="leer = wie Erstattung" />
                    <x-nx-input-text name="datevRueckbelastung19" label="Konto für Rückbelastungen 19 %" wire:model="datevRueckbelastung19" placeholder="leer = wie Erstattung" />
                </div>
            @endif
        </div>
    </div>
</x-nx-card>
