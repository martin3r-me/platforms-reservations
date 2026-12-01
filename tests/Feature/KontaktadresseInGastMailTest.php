<?php

namespace Platform\Reservation\Tests\Feature;

use PHPUnit\Framework\Attributes\Test;
use Platform\Reservation\Models\CheckoutSetting;
use Platform\Reservation\Tests\Concerns\ErzeugtTermine;
use Platform\Reservation\Tests\TestCase;

/**
 * Was im Fuss jeder Gast-Mail steht, ist ein Versprechen.
 *
 * Bis zum 01.12.2026 stand dort "bei Fragen antworten Sie bitte direkt auf
 * diese Nachricht". Eine Antwort geht an den Postmark-Absender, und auf dessen
 * Postfach hat das Haus meist keinen Zugriff - der Gast schrieb ins Leere. Bei
 * einer Stornomail genau dann, wenn er dringend jemanden braucht.
 *
 * Geprueft wird beides: welche Adresse gilt (Modell) und was der Gast daraus
 * liest (Vorlage). Der zweite Teil ist der wichtigere - eine korrekt
 * ermittelte Adresse, die in der Mail nicht auftaucht, hilft niemandem.
 */
class KontaktadresseInGastMailTest extends TestCase
{
    use ErzeugtTermine;

    protected function setUp(): void
    {
        parent::setUp();

        // Der ServiceProvider bleibt draussen (siehe TestCase) - fuer eine
        // Vorlage genuegt der Namensraum, und der kostet nichts.
        \Illuminate\Support\Facades\View::addNamespace('reservation', __DIR__ . '/../../resources/views');
    }

    private function einstellungen(array $abweichend = []): CheckoutSetting
    {
        return CheckoutSetting::updateOrCreate(['team_id' => $this->teamId], $abweichend);
    }

    private function fuss(?string $kontakt): string
    {
        return view('reservation::emails.partials.antwort-hinweis', ['kontaktEmail' => $kontakt])->render();
    }

    #[Test]
    public function die_eigene_adresse_gilt(): void
    {
        $einst = $this->einstellungen([
            'contact_email' => 'pauseplus@beispielhaus.de',
            'issuer'        => ['name' => 'Beispielhaus', 'email' => 'rechnung@beispielhaus.de'],
        ]);

        $this->assertSame('pauseplus@beispielhaus.de', $einst->kontaktEmail());
    }

    #[Test]
    public function ohne_eigene_adresse_gilt_die_aus_den_rechnungsangaben(): void
    {
        $einst = $this->einstellungen([
            'contact_email' => null,
            'issuer'        => ['name' => 'Beispielhaus', 'email' => 'rechnung@beispielhaus.de'],
        ]);

        $this->assertSame('rechnung@beispielhaus.de', $einst->kontaktEmail());
    }

    #[Test]
    public function ohne_jede_adresse_kommt_null(): void
    {
        // Nicht etwa ein leerer String: Die Vorlage entscheidet an genau
        // diesem Wert, ob sie ueberhaupt eine Adresse nennt.
        $einst = $this->einstellungen(['contact_email' => '   ', 'issuer' => ['name' => 'Beispielhaus']]);

        $this->assertNull($einst->kontaktEmail());
    }

    #[Test]
    public function der_fuss_nennt_die_adresse_und_bittet_um_keine_antwort(): void
    {
        $html = $this->fuss('pauseplus@beispielhaus.de');

        $this->assertStringContainsString('nicht direkt auf diese Nachricht', $html);
        $this->assertStringContainsString('mailto:pauseplus@beispielhaus.de', $html);
        $this->assertStringContainsString('pauseplus@beispielhaus.de</a>', $html);
    }

    #[Test]
    public function ohne_adresse_fordert_der_fuss_nichts(): void
    {
        $html = trim($this->fuss(null));

        // Jemanden zu bitten, NICHT zu antworten, ohne ihm zu sagen wohin,
        // waere schlechter als der alte Satz.
        $this->assertSame('Diese E-Mail wurde automatisch erstellt.', $html);
        $this->assertStringNotContainsString('mailto:', $html);
    }

    #[Test]
    public function die_mail_vorschau_rendert_mit_der_kontaktadresse(): void
    {
        // Die Vorschau baut eine Bestellung, die es nicht gibt: Modelle ohne
        // Datensatz, Beziehungen von Hand gesetzt. Faellt dabei eine weg,
        // stirbt die Vorlage - und zwar erst im Browser dessen, der gerade
        // seine Einstellungen pruefen wollte.
        $html = view('reservation::emails.order-confirmation', [
            'order'        => \Platform\Reservation\Http\Controllers\MailPreviewController::beispielBestellung($this->teamId),
            'kontaktEmail' => 'pauseplus@beispielhaus.de',
            'receiptUrl'   => '#',
            'cancelUrl'    => null,
            'bewirtungUrl' => '#',
        ])->render();

        $this->assertStringContainsString('Erika Mustermann', $html);
        // Das Bundle als EINE Position - nicht seine beiden Bestandteile.
        $this->assertStringContainsString('Brezel + Bier', $html);
        $this->assertStringNotContainsString('2,20', $html);
        $this->assertStringContainsString('Pause · 19:30–19:50 Uhr', $html);
        $this->assertStringContainsString('pauseplus@beispielhaus.de', $html);
    }

    #[Test]
    public function keine_gast_mail_verspricht_noch_eine_antwort_auf_die_mail(): void
    {
        // Beide Vorlagen taten das, mit verschiedenen Worten. Der Test haengt
        // deshalb am Verzeichnis und nicht an zwei Dateinamen: Die dritte
        // Gast-Mail soll nicht wieder damit anfangen.
        $gefunden = [];

        foreach (glob(__DIR__ . '/../../resources/views/emails/*.blade.php') as $datei) {
            $inhalt = file_get_contents($datei);

            foreach (['antworten Sie bitte direkt', 'antworten Sie einfach auf diese'] as $satz) {
                if (str_contains($inhalt, $satz)) {
                    $gefunden[] = basename($datei) . ': ' . $satz;
                }
            }
        }

        $this->assertSame([], $gefunden, "Diese Vorlagen versprechen eine Antwort:\n" . implode("\n", $gefunden));
    }
}
