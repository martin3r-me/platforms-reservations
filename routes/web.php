<?php

use Illuminate\Support\Facades\Route;
use Platform\Reservation\Livewire\BookingList;
use Platform\Reservation\Livewire\BookingCreate;
use Platform\Reservation\Livewire\FloorPlanEditor;
use Platform\Reservation\Livewire\MenuManager;
use Platform\Reservation\Livewire\MenuImport;
use Platform\Reservation\Livewire\Export;
use Platform\Reservation\Livewire\VenueManager;
use Platform\Reservation\Livewire\SalesListManager;
use Platform\Reservation\Livewire\EventManager;
use Platform\Reservation\Livewire\EventOrders;

// Prefix + Middleware (web/auth/Modul-Guard/Permission) kommen aus ModuleRouter::group().
// Route-Namen daher voll qualifiziert ('reservation.*').

// Dashboard (Kennzahlen, nächste Termine, neueste Buchungen)
Route::get('/', \Platform\Reservation\Livewire\Dashboard::class)->name('reservation.dashboard');
// Posteingang: chronologischer Feed neuer Bestellungen & Storno-Anfragen (Team-geteilt)
Route::get('/inbox', \Platform\Reservation\Livewire\Inbox::class)->name('reservation.inbox.index');
// Alle Buchungen (Browse/Filter/Detail) – nicht mehr in der Hauptnavigation
Route::get('/bookings', BookingList::class)->name('reservation.bookings.index');
Route::get('/bookings/create', BookingCreate::class)->name('reservation.bookings.create');
// Alt-Link: Storno-Anfragen sind in den Posteingang integriert
Route::get('/cancellations', fn () => redirect()->route('reservation.inbox.index'))->name('reservation.cancellations.index');

// Veranstaltungen (operative Durchführung): nur Termine mit Buchungen, operative Aktionen
Route::get('/operations', \Platform\Reservation\Livewire\EventOperations::class)->name('reservation.operations.index');

// Termine (Verwaltung: Veranstaltungen mit Pausen-Slots und Räumen anlegen/pflegen)
Route::get('/events', EventManager::class)->name('reservation.events.index');

// VA-Dashboard: operativer Hub einer Veranstaltung (Küche + Laufzettel)
Route::get('/events/{eventId}/dashboard', \Platform\Reservation\Livewire\EventDashboard::class)->name('reservation.events.dashboard');

// Küchen-Übersicht: Gesamtbestellungen eines Termins je Pause
Route::get('/events/{eventId}/orders', EventOrders::class)->name('reservation.events.orders');

// Laufzettel (Function Sheet) als vollwertige In-App-View
Route::get('/events/{eventId}/function', \Platform\Reservation\Livewire\EventFunctionSheet::class)->name('reservation.events.function');

// Venues & Tischpläne verwalten
Route::get('/venues', VenueManager::class)->name('reservation.venues.index');

// Tischplan (Admin)
Route::get('/floor-plan/{venueId}/edit/{floorPlanId?}', FloorPlanEditor::class)
    ->name('reservation.floor-plan.editor');

// Verkaufslisten (segmentierte Sortimente)
Route::get('/sales-lists', SalesListManager::class)->name('reservation.sales-lists.index');

// Menü-Verwaltung
Route::get('/menu', MenuManager::class)->name('reservation.menu.index');
Route::get('/menu/import', MenuImport::class)->name('reservation.menu.import');
Route::get('/menu/import/vorlage', \Platform\Reservation\Http\Controllers\MenuImportSampleController::class)->name('reservation.menu.import.sample');

// Abholstationen: der zweite moegliche Zielort einer Buchung, neben dem Tisch.
Route::get('/stations', \Platform\Reservation\Livewire\StationManager::class)->name('reservation.stations.index');

// Alt-Link: Die Drop-off-Slots waren der Vorlaeufer der Abholstationen und sind
// am 03.09.2026 entfernt worden. Der Pfad bleibt als Weiterleitung stehen -
// Lesezeichen und aeltere Verweise laufen sonst ins Leere.
Route::get('/dropoff', fn () => redirect()->route('reservation.stations.index'))->name('reservation.dropoff.index');

// Export
Route::get('/export', Export::class)->name('reservation.export');

// Bestellwege: wo abgebrochen wird, ueber alle Termine hinweg
Route::get('/checkouts', \Platform\Reservation\Livewire\CheckoutStats::class)->name('reservation.checkouts.stats');

// Artikel-Auswertung (Mengen und Umsaetze je Artikel)
Route::get('/products', \Platform\Reservation\Livewire\ProductStats::class)->name('reservation.products.stats');

// Finanzen (Umsatz nach Monaten/Terminen)
Route::get('/finance', \Platform\Reservation\Livewire\Finance::class)->name('reservation.finance.index');

// Zahlungseinstellungen sind in die allgemeinen Einstellungen integriert (Alt-Link umgeleitet).
Route::get('/settings/payment', fn () => redirect()->route('reservation.settings.checkout'))->name('reservation.settings.payment');

// Checkout-Texte (18+, Rechtstext, Datenschutz-Link)
Route::get('/settings/checkout', \Platform\Reservation\Livewire\CheckoutSettings::class)->name('reservation.settings.checkout');
// Testbeleg mit den aktuellen Branding-Einstellungen (keine echte Bestellung).
Route::get('/settings/receipt-preview', \Platform\Reservation\Http\Controllers\ReceiptPreviewController::class)
    ->name('reservation.settings.receipt-preview');

// Die Bestellbestaetigung als Mail ansehen - ebenfalls ohne echte Bestellung.
Route::get('/settings/mail-preview', \Platform\Reservation\Http\Controllers\MailPreviewController::class)
    ->name('reservation.settings.mail-preview');

Route::get('/settings/declarations', \Platform\Reservation\Livewire\DeclarationSettings::class)->name('reservation.settings.declarations');
Route::get('/settings/holding-classes', \Platform\Reservation\Livewire\HoldingClassSettings::class)->name('reservation.settings.holding-classes');
