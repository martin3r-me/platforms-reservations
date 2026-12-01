<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Die Adresse, unter der der Gast das Haus erreicht.
 *
 * Bis hierher stand in jeder Gast-Mail "bei Fragen antworten Sie bitte direkt
 * auf diese Nachricht". Das stimmte nicht: Geantwortet wird an den
 * Postmark-Absender, und auf dessen Postfach hat das Haus in der Regel keinen
 * Zugriff. Die Antwort des Gastes lief also ins Leere - bei einer Stornomail
 * genau dann, wenn er dringend jemanden braucht.
 *
 * Getrennt von issuer['email']: Das ist die Rechnungsadresse fuer den Beleg,
 * hier geht es um die Stelle, die Gastfragen beantwortet. Oft dieselbe, nicht
 * immer - deshalb ein eigenes Feld mit genau diesem Rueckfall.
 *
 * 190 Zeichen wie ueblich bei indexierbaren Mail-Spalten.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservation_checkout_settings', function (Blueprint $table) {
            $table->string('contact_email', 190)->nullable()->after('confirmation_channel_id');
        });
    }

    public function down(): void
    {
        Schema::table('reservation_checkout_settings', function (Blueprint $table) {
            $table->dropColumn('contact_email');
        });
    }
};
