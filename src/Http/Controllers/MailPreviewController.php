<?php

namespace Platform\Reservation\Http\Controllers;

use Illuminate\Support\Facades\Auth;
use Platform\Reservation\Models\Booking;
use Platform\Reservation\Models\BookingItem;
use Platform\Reservation\Models\CheckoutSetting;
use Platform\Reservation\Models\Event;
use Platform\Reservation\Models\EventSlot;
use Platform\Reservation\Models\MenuItem;
use Platform\Reservation\Models\Order;
use Platform\Reservation\Models\Table;

/**
 * Die Bestellbestätigung ansehen, ohne eine Bestellung auszulösen.
 *
 * Was in dieser Mail steht, hat bisher niemand gesehen, der sie einstellt: Der
 * Absender liess sich waehlen, die Kontaktadresse hinterlegen - wie das beim
 * Gast ankommt, zeigte sich erst an der ersten echten Bestellung. Genau so ist
 * der falsche Satz "antworten Sie bitte direkt auf diese Nachricht" monatelang
 * stehen geblieben.
 *
 * Die Beispielbestellung wird NICHT gespeichert - alle Modelle entstehen nur
 * im Speicher. Dieselben Artikel und Betraege wie im Testbeleg, damit beide
 * Vorschauen dieselbe Bestellung zeigen.
 *
 * Die Links (Beleg, Storno) zeigen bewusst ins Leere: Sie waeren sonst
 * signierte Links auf eine Bestellung, die es nicht gibt.
 */
class MailPreviewController
{
    public function __invoke()
    {
        $teamId = Auth::user()?->current_team_id;

        if (! $teamId) {
            abort(403);
        }

        $settings = CheckoutSetting::forTeam((int) $teamId);

        $html = view('reservation::emails.order-confirmation', [
            'order'        => self::beispielBestellung((int) $teamId),
            'kontaktEmail' => $settings->kontaktEmail(),
            // Die Beleg-Links fuehren auf die Testbelege, nicht ins Leere:
            // Was der Gast anklickt, soll sich auch hier anklicken lassen -
            // sonst prueft man die Mail und den Beleg in zwei Schritten und
            // sieht nie, dass der eine den anderen verspricht.
            'receiptUrl'   => route('reservation.settings.receipt-preview'),
            'bewirtungUrl' => route('reservation.settings.receipt-preview', ['type' => 'bewirtungsbeleg']),
            // Der Storno-Block steht nur in der Mail, wenn Selbst-Storno auch
            // wirklich an ist - die Vorschau soll nichts zeigen, was der Gast
            // nie bekommt. Ein Ziel hat er nicht: Der Link gehoert zu einer
            // Bestellung, und die gibt es hier nicht.
            'cancelUrl'    => $settings->cancellationEnabled() ? '#' : null,
        ])->render();

        // Die Mail kommt in einen Rahmen, der sagt, was an dieser einen
        // Beispielbestellung nicht allgemeingueltig ist - allen voran der
        // Bewirtungsbeleg, den nur Gaeste mit Firmenangabe bekommen.
        return response(
            view('reservation::partials.mail-vorschau', ['mail' => $html])->render(),
            200,
            ['Content-Type' => 'text/html; charset=utf-8'],
        );
    }

    /**
     * Eine Bestellung, wie sie die Vorlage erwartet - nur im Speicher.
     *
     * Oeffentlich und statisch, damit ein Test die Vorlage damit rendern kann:
     * Eine Vorschau, die erst im Browser auffaellt, ist keine.
     */
    public static function beispielBestellung(int $teamId): Order
    {
        // Dieselbe Beispielbestellung wie im Testbeleg, Firma eingeschlossen:
        // Nur mit ihr zeigt die Mail den Link zum Bewirtungsbeleg - und genau
        // der ist der, den sonst niemand zu Gesicht bekommt.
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
        $order->uuid         = 'VORSCHAU-' . str_pad((string) $teamId, 4, '0', STR_PAD_LEFT);
        $order->total_amount = 9.00;
        $order->setRelation('event', new Event(['name' => 'Beispiel-Veranstaltung', 'date' => now()]));
        $order->setRelation('payment', null);

        $buchung = new Booking(['guest_name' => $order->customerName(), 'guest_count' => 2]);
        $buchung->date = now();
        $buchung->setRelation('slot', new EventSlot(['name' => 'Pause', 'time_start' => '19:30', 'time_end' => '19:50']));
        // Der Raum bleibt leer gesetzt, nicht ungesetzt: Sonst fragt zielort()
        // die Beziehung nach - an einem Modell, das es in der Datenbank nicht gibt.
        $tisch = new Table(['label' => 'Stehtisch 1']);
        $tisch->setRelation('floorPlan', null);
        $buchung->setRelation('table', $tisch);
        $buchung->setRelation('pickupStation', null);
        $buchung->setRelation('items', self::beispielPositionen());

        $order->setRelation('bookings', collect([$buchung]));

        return $order;
    }

    /**
     * Ein Einzelartikel und ein Bundle - dieselbe Mischung wie im Testbeleg.
     *
     * Das Bundle muss dabei sein: Es ist der einzige Fall, in dem die Mail
     * anders rechnet als die Datenbank (ein Preis statt der anteiligen
     * Betraege), und genau daran faellt ein Darstellungsfehler auf.
     */
    protected static function beispielPositionen(): \Illuminate\Support\Collection
    {
        $pos = function (string $name, int $menge, float $preis, float $satz, ?string $ref = null, ?string $bundle = null): BookingItem {
            $item = new BookingItem([
                'quantity'        => $menge,
                'unit_price'      => $preis,
                'tax_rate'        => $satz,
                'bundle_ref'      => $ref,
                'bundle_quantity' => $ref ? 1 : null,
            ]);
            $item->setRelation('menuItem', new MenuItem(['name' => $name]));
            $item->setRelation('bundleMenuItem', $bundle ? new MenuItem(['name' => $bundle]) : null);

            return $item;
        };

        return collect([
            $pos('Apfelschorle', 1, 3.10, 19.0),
            // Zwei Zeilen, EIN Bundle: zusammengefasst ergibt das 5,90 €.
            $pos('Brezel',       1, 2.20, 7.0,  'b1', 'Brezel + Bier'),
            $pos('Bier 0,3 l',   1, 3.70, 19.0, 'b1', 'Brezel + Bier'),
        ]);
    }
}
