{{-- Bestellbestätigung (E-Mail-Absender) --}}
<x-nx-card flush>
    <div class="flex items-center gap-2 border-b border-[color:var(--nx-line)] px-4 py-3">
        @svg('heroicon-o-envelope', 'w-4 h-4 text-[color:var(--nx-muted)]')
        <h2 class="m-0 text-xs font-semibold text-[color:var(--nx-text)]">Bestellbestätigung (E-Mail)</h2>
        {{-- Derselbe Knopf wie beim Beleg-Design.

             Das PDF, das hier verschickt wird, liess sich nur unter
             "Belege & Druck" ansehen - also genau dort NICHT, wo man ueber den
             Versand entscheidet. Wer den Absender einstellt, will wissen, was
             beim Gast ankommt. --}}
        <div class="ml-auto flex shrink-0 items-center gap-2">
            {{-- Die Mail zuerst: Sie ist das, was der Gast oeffnet. Das PDF
                 haengt darin als Link. --}}
            <x-nx-button :href="route('reservation.settings.mail-preview')" target="_blank">
                @svg('heroicon-o-envelope-open', 'w-4 h-4')
                <span>Mail ansehen</span>
            </x-nx-button>
            @include('reservation::partials.settings.beleg-vorschau')
        </div>
    </div>
    <div class="p-5">
        @if (count($emailChannels))
            <x-nx-input-select
                name="confirmationChannelId"
                label="Absender für Bestellbestätigungen"
                :options="$emailChannels"
                :nullable="true"
                nullLabel="— kein Versand —"
                wire:model="confirmationChannelId"
            />
            <p class="mt-1 text-[11px] text-[color:var(--nx-muted)]">Wähle den Postmark-Absender (aus dem CRM), über den die „Vielen Dank für Ihre Bestellung"-Mail verschickt wird. <strong>Ohne Auswahl wird keine Bestätigung versendet</strong> (kein Standard-Absender).</p>
            <p class="mt-2 text-[11px] text-[color:var(--nx-muted)]">Die Mail verlinkt die Bestellbestätigung als PDF – bei Bestellungen mit Firmenangabe zusätzlich den Bewirtungsbeleg. Der <strong>Testbeleg</strong> oben zeigt die Bestellbestätigung mit den zuletzt <em>gespeicherten</em> Einstellungen aus „Belege &amp; Druck“.</p>
        @else
            <p class="text-[11px] text-[color:var(--nx-muted)] m-0">Es sind keine aktiven Postmark-E-Mail-Absender im CRM vorhanden. Lege zuerst im CRM einen E-Mail-Channel (Provider Postmark) an – dann kannst du ihn hier auswählen.</p>
        @endif

        {{-- Die Adresse für Gastfragen.

             Gehört hierher und nicht zu den Rechnungsangaben: Sie steht im Fuß
             der Gast-Mails, nicht auf dem Beleg. Antworten auf die Mail selbst
             landen beim Postmark-Absender – auf dessen Postfach hat das Haus in
             der Regel keinen Zugriff. --}}
        @php
            // Der Rueckfall wird aus dem FORMULAR gelesen, nicht aus dem
            // gespeicherten Datensatz: Wer die Rechnungsadresse gerade
            // eintraegt, soll hier sofort sehen, was dann gilt.
            $rechnungsMail = trim((string) ($issuer['email'] ?? ''));
        @endphp
        <div class="mt-5 border-t border-[color:var(--nx-line)] pt-5">
            <x-nx-input-text name="contactEmail" label="Kontaktadresse für Gastfragen" size="sm"
                wire:model.live="contactEmail" errorKey="contactEmail"
                placeholder="{{ $rechnungsMail ?: 'pauseplus@beispiel.de' }}" />
            <p class="mt-1 text-[11px] text-[color:var(--nx-muted)]">
                Steht im Fuß jeder Gast-Mail – Bestätigung und Storno: „bitte antworten Sie nicht direkt auf diese Nachricht. Bei Fragen erreichen Sie uns unter …".
                @if (trim($contactEmail) === '')
                    @if ($rechnungsMail)
                        Ohne eigenen Eintrag gilt die E-Mail aus den Rechnungsangaben: <strong>{{ $rechnungsMail }}</strong>.
                    @else
                        <strong>Ohne Eintrag nennt die Mail keine Adresse</strong> – der Gast liest dann nur, dass die Mail automatisch erstellt wurde.
                    @endif
                @endif
            </p>
        </div>
    </div>
</x-nx-card>
