<?php

namespace Platform\Reservation\Tests\Feature;

use PHPUnit\Framework\Attributes\Test;
use Platform\Reservation\Http\Controllers\ReceiptPreviewController;
use Platform\Reservation\Models\CheckoutSetting;
use Platform\Reservation\Tests\Concerns\ErzeugtTermine;
use Platform\Reservation\Tests\TestCase;

/**
 * Die Vorschauen bauen Bestellungen, die es nicht gibt.
 *
 * Modelle ohne Datensatz, Beziehungen von Hand gesetzt - faellt dabei eine
 * weg, stirbt die Vorlage. Und zwar im Browser dessen, der gerade seine
 * Einstellungen pruefen wollte, also an der denkbar unpassendsten Stelle.
 *
 * Gerendert wird nur die Vorlage, nicht das PDF: dompdf gehoert zur
 * Wirts-App. Ein Fehlschlag daran waere eine Aussage ueber die Testumgebung,
 * die Variablen und Beziehungen prueft der Lauf vollstaendig.
 */
class VorschauRendertTest extends TestCase
{
    use ErzeugtTermine;

    protected function setUp(): void
    {
        parent::setUp();

        \Illuminate\Support\Facades\View::addNamespace('reservation', __DIR__ . '/../../resources/views');
    }

    private function daten(): array
    {
        $einst = CheckoutSetting::updateOrCreate(['team_id' => $this->teamId], [
            'issuer' => ['name' => 'Beispielhaus GmbH', 'street' => 'Weg 1', 'zip' => '42103', 'city' => 'Wuppertal'],
        ]);

        return ReceiptPreviewController::sampleData($einst, $this->teamId);
    }

    #[Test]
    public function der_testbeleg_rendert(): void
    {
        $html = view('reservation::pdf.order-receipt', $this->daten())->render();

        $this->assertStringContainsString('Erika Mustermann', $html);
        $this->assertStringContainsString('Brezel + Bier', $html);
        // Zwei Steuersaetze - daran haengt die MwSt-Aufschluesselung.
        $this->assertStringContainsString('19', $html);
        $this->assertStringContainsString('7', $html);
    }

    #[Test]
    public function der_rahmen_sagt_dass_der_bewirtungsbeleg_nicht_immer_kommt(): void
    {
        // Die Vorschau zeigt EINE Bestellung - mit Firma, sonst waere der
        // Bewirtungsbeleg nicht zu sehen. Ohne diesen Hinweis erwartet ihn
        // jemand in jeder Mail.
        $html = view('reservation::partials.mail-vorschau', [
            'mail' => '<html><body style="color:red">Mail mit "Anfuehrungszeichen"</body></html>',
        ])->render();

        $this->assertStringContainsString('Firma', $html);
        $this->assertStringContainsString('Bewirtungsbeleg', $html);

        // Die Mail steckt im srcdoc und muss dort maskiert stehen: Ein rohes
        // Anfuehrungszeichen beendet das Attribut, und der Rest der Mail
        // landet als Markup in der Seite.
        $this->assertStringContainsString('srcdoc="', $html);
        $this->assertStringContainsString('&quot;Anfuehrungszeichen&quot;', $html);
        $this->assertStringNotContainsString('<body style="color:red">', $html);
    }

    #[Test]
    public function der_bewirtungsbeleg_rendert(): void
    {
        // Er braucht mehr als der Testbeleg: Firma, Anschrift und den Ort der
        // Bewirtung. Ohne Firma gaebe es ihn beim echten Gast gar nicht.
        $html = view('reservation::pdf.bewirtungsbeleg', $this->daten())->render();

        $this->assertStringContainsString('Musterfirma GmbH', $html);
        $this->assertStringContainsString('Musterweg 1', $html);
        // Ohne Venue am Beispieltermin faellt der Ort auf den Terminnamen zurueck.
        $this->assertStringContainsString('Beispiel-Veranstaltung', $html);
        $this->assertStringContainsString('Bewirtete Personen', $html);
    }
}
