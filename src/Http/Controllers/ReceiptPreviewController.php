<?php

namespace Platform\Reservation\Http\Controllers;

use Illuminate\Support\Facades\Auth;
use Platform\Reservation\Models\CheckoutSetting;
use Platform\Reservation\Models\Event;
use Platform\Reservation\Models\Order;
use Platform\Reservation\Support\Vat;

/**
 * Testbeleg mit den aktuellen Branding-Einstellungen.
 *
 * Ohne Vorschau müsste man für jede Farb- oder Logoänderung eine echte
 * Bestellung durchspielen – das macht aus einer Einstellung ein Support-Thema.
 *
 * Die Beispielbestellung wird NICHT gespeichert: die Models werden nur im
 * Speicher aufgebaut und den Vorlagen übergeben.
 */
class ReceiptPreviewController
{
    public function __invoke(\Illuminate\Http\Request $request)
    {
        $teamId = Auth::user()?->current_team_id;

        if (! $teamId) {
            abort(403);
        }

        // Dieselben zwei Belege, die der Gast in der Mail verlinkt bekommt -
        // sonst laesst sich genau der eine, der Steuerrelevanz hat, nie
        // ansehen, ohne eine Firmenbestellung durchzuspielen.
        $bewirtung = $request->query('type') === 'bewirtungsbeleg';
        $ansicht   = $bewirtung ? 'reservation::pdf.bewirtungsbeleg' : 'reservation::pdf.order-receipt';

        $settings = CheckoutSetting::forTeam((int) $teamId);
        $html     = view($ansicht, self::sampleData($settings, (int) $teamId))->render();

        try {
            $pdf = $this->renderPdf($html);
        } catch (\Throwable $e) {
            report($e);
            abort(500, 'Vorschau konnte nicht erstellt werden.');
        }

        return response($pdf, 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . ($bewirtung ? 'Bewirtungsbeleg' : 'Beleg') . '-Vorschau.pdf"',
        ]);
    }

    /**
     * Beispieldaten in der Form, die order-receipt.blade.php erwartet.
     * Bewusst zwei Steuersätze, damit die MwSt-Aufschlüsselung sichtbar wird.
     *
     * Oeffentlich und statisch, damit ein Test beide Vorlagen damit rendern
     * kann: Eine Vorschau, die erst im Browser auffaellt, ist keine.
     */
    public static function sampleData(CheckoutSetting $settings, int $teamId): array
    {
        $event = new Event(['name' => 'Beispiel-Veranstaltung', 'date' => now()]);
        // Leer GESETZT, nicht ungesetzt: Der Bewirtungsbeleg fragt nach dem
        // Ort und wuerde sonst eine Beziehung an einem Modell nachladen,
        // das es in der Datenbank nicht gibt.
        $event->setRelation('venue', null);

        // Mit Firma und Anschrift: Ohne sie bliebe im Bewirtungsbeleg genau
        // der Block leer, wegen dem es ihn gibt.
        $order = new Order([
            'team_id'         => $teamId,
            'first_name'      => 'Erika',
            'last_name'       => 'Mustermann',
            'email'           => 'erika@example.org',
            'company'         => 'Musterfirma GmbH',
            'billing_street'  => 'Musterweg 1',
            'billing_zip'     => '42103',
            'billing_city'    => 'Wuppertal',
            'billing_country' => 'DE',
            'status'          => Order::STATUS_CONFIRMED,
        ]);
        $order->uuid = 'VORSCHAU-' . str_pad((string) $teamId, 4, '0', STR_PAD_LEFT);
        $order->setRelation('event', $event);
        $order->setRelation('bookings', collect());

        // Bewusst gemischt: Einzelartikel mit zwei Steuersätzen UND ein Bundle,
        // damit die Vorschau beide Darstellungen zeigt.
        $items = [
            ['name' => 'Apfelschorle', 'quantity' => 1, 'unit_price' => 3.10, 'tax_rate' => 19.0],
        ];

        // Bundle "Brezel + Bier" für 5,90 €, proportional aufgeteilt
        // (2,50 + 4,20 = 6,70 einzeln → 2,20 und 3,70).
        $bundleItems = [
            ['name' => 'Brezel',     'quantity' => 1, 'unit_price' => 2.20, 'tax_rate' => 7.0],
            ['name' => 'Bier 0,3 l', 'quantity' => 1, 'unit_price' => 3.70, 'tax_rate' => 19.0],
        ];

        $byRate = [];

        $addTotals = function (array &$rows) use (&$byRate) {
            foreach ($rows as $i => $line) {
                $rows[$i]['total'] = round($line['quantity'] * $line['unit_price'], 2);
                $key = (string) $line['tax_rate'];
                $byRate[$key] = round(($byRate[$key] ?? 0) + $rows[$i]['total'], 2);
            }
        };

        $addTotals($items);
        $addTotals($bundleItems);

        $bundleTotal = round(array_sum(array_column($bundleItems, 'total')), 2);

        $vat = [];
        $totalNet = $totalVat = $totalGross = 0.0;
        ksort($byRate);

        foreach ($byRate as $rate => $gross) {
            $b = Vat::fromGross($gross, (float) $rate);
            $vat[] = ['tax_rate' => (float) $rate] + $b;
            $totalNet   = round($totalNet + $b['net'], 2);
            $totalVat   = round($totalVat + $b['vat'], 2);
            $totalGross = round($totalGross + $b['gross'], 2);
        }

        return [
            'order'       => $order,
            'issuer'      => $settings->issuer(),
            'branding'    => $settings->receiptBranding(),
            // Flache Liste (Bewirtungsbeleg): Einzelartikel, dann das Bundle als
            // EINE Position mit Inhalt statt Einzelbeträgen – wie im echten Beleg.
            'lines'       => array_merge(
                array_map(fn ($l) => $l + ['contents' => [], 'is_bundle' => false], $items),
                [[
                    'name'     => 'Brezel + Bier',
                    'quantity' => 1,
                    'tax_rate' => null,   // Bundle umfasst mehrere Sätze
                    'total'    => $bundleTotal,
                    'contents' => ['Brezel' => 1, 'Bier 0,3 l' => 1],
                ]],
            ),
            // Blöcke (Bestellbestätigung): Einzelartikel und ein Bundle
            'groups'      => [[
                'slot'   => 'Pause',
                'table'  => 'Stehtisch 1',
                'room'   => 'Saal',
                'blocks' => array_merge(
                    array_map(fn ($l) => $l + ['is_bundle' => false, 'contents' => []], $items),
                    [[
                        'is_bundle' => true,
                        'name'     => 'Brezel + Bier',
                        'quantity' => 1,
                        'total'    => $bundleTotal,
                        'contents' => ['Brezel' => 1, 'Bier 0,3 l' => 1],
                    ]],
                ),
            ]],
            'vat'         => $vat,
            'total_net'   => $totalNet,
            'total_vat'   => $totalVat,
            'total_gross' => $totalGross,
            'date'        => now(),
        ];
    }

    /** Wie im OrderReceiptController: dompdf bevorzugt, sonst Core-Renderer. */
    protected function renderPdf(string $html): string
    {
        if (class_exists(\Barryvdh\DomPDF\Facade\Pdf::class)) {
            return \Barryvdh\DomPDF\Facade\Pdf::loadHTML($html)->setPaper('a4')->output();
        }

        if (class_exists(\Platform\Core\Services\Documents\PdfRenderer::class)) {
            return app(\Platform\Core\Services\Documents\PdfRenderer::class)->render($html);
        }

        throw new \RuntimeException('Kein PDF-Renderer verfügbar.');
    }
}
