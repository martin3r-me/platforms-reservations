<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Erstattungen und Rückbelastungen für den DATEV-Buchungsstapel.
 *
 * ZWEI Dinge, weil das eine ohne das andere nicht geht:
 *
 * 1. Eine eigene Tabelle je Rückfluss. An der Zahlung steht bisher nur EINE
 *    Summe (refunded_amount) und ein Zeitpunkt, der nur bei voller Erstattung
 *    gesetzt wird. Die Buchhaltung bucht aber am Tag der Erstattung – und
 *    zwei Teilerstattungen in zwei Monaten sind zwei Buchungen. Aus einer
 *    Summe lässt sich das nicht zurückrechnen.
 *
 * 2. Die Antworten der Buchhaltung als Einstellungen. Konto, Datum, Umgang
 *    mit Rückbelastungen und der Verweis aufs Original sind Entscheidungen
 *    der jeweiligen Kanzlei, nicht von PausePlus. Die Vorgaben sind die
 *    Antworten des ersten Hauses (10.12.2026): dasselbe Erlöskonto, Tag der
 *    Erstattung, Rückbelastungen getrennt, Verweis im Buchungstext.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reservation_refunds', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('team_id')->index();
            $table->foreignId('order_id')->constrained('reservation_orders')->restrictOnDelete();
            $table->foreignId('payment_id')->constrained('reservation_payments')->restrictOnDelete();
            // refund = von uns oder im Mollie-Dashboard ausgelöst,
            // chargeback = die Bank hat zurückgebucht.
            $table->string('kind', 12)->default('refund');
            $table->decimal('amount', 10, 2);
            // Wann das Geld zurückging – genauer: wann wir es erfahren haben.
            $table->timestamp('booked_at')->index();
            $table->timestamps();

            $table->index(['order_id', 'kind']);
        });

        Schema::table('reservation_checkout_settings', function (Blueprint $table) {
            // Leer = dasselbe Erlöskonto wie der Umsatz.
            $table->string('datev_erstattung_7', 9)->nullable()->after('datev_modus');
            $table->string('datev_erstattung_19', 9)->nullable()->after('datev_erstattung_7');
            $table->string('datev_erstattung_datum', 12)->default('erstattung')->after('datev_erstattung_19');
            $table->string('datev_erstattung_verweis', 12)->default('text')->after('datev_erstattung_datum');
            $table->boolean('datev_rueckbelastung_getrennt')->default(true)->after('datev_erstattung_verweis');
            // Leer = dieselben Konten wie die Erstattung.
            $table->string('datev_rueckbelastung_7', 9)->nullable()->after('datev_rueckbelastung_getrennt');
            $table->string('datev_rueckbelastung_19', 9)->nullable()->after('datev_rueckbelastung_7');
        });

        // Altbestand: Was an den Zahlungen schon als zurückgeflossen steht,
        // bekommt EINE Zeile. Mehr gibt die Summe nicht her – der Zeitpunkt
        // ist der der vollen Erstattung, sonst die letzte Änderung der
        // Zahlung. Ohne das fehlten die bisherigen Rückflüsse im Stapel.
        $zeilen = DB::table('reservation_payments as p')
            ->join('reservation_orders as o', 'o.id', '=', 'p.order_id')
            ->where('p.refunded_amount', '>', 0)
            ->get(['p.id', 'p.order_id', 'o.team_id', 'p.refunded_amount', 'p.refunded_at', 'p.updated_at', 'p.status']);

        foreach ($zeilen as $z) {
            DB::table('reservation_refunds')->insert([
                'team_id'    => $z->team_id,
                'order_id'   => $z->order_id,
                'payment_id' => $z->id,
                'kind'       => $z->status === 'charged_back' ? 'chargeback' : 'refund',
                'amount'     => $z->refunded_amount,
                'booked_at'  => $z->refunded_at ?? $z->updated_at ?? now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('reservation_checkout_settings', function (Blueprint $table) {
            $table->dropColumn([
                'datev_erstattung_7', 'datev_erstattung_19', 'datev_erstattung_datum',
                'datev_erstattung_verweis', 'datev_rueckbelastung_getrennt',
                'datev_rueckbelastung_7', 'datev_rueckbelastung_19',
            ]);
        });

        Schema::dropIfExists('reservation_refunds');
    }
};
