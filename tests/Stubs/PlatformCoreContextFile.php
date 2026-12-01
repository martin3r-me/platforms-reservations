<?php

namespace Platform\Core\Models;

use Illuminate\Database\Eloquent\Model;

/*
 * Platzhalter für die Datei-Ablage der Plattform.
 *
 * Wie beim User-Stub: Die Klasse kommt im Betrieb aus der Wirts-App, das
 * Modul hängt nicht an platforms-core. Gebraucht wird sie, sobald etwas das
 * Beleg-Logo anfasst - receiptBranding() fragt die Beziehung ab, und ohne die
 * Klasse stirbt schon das Rendern einer Vorlage, in der gar kein Logo steckt.
 *
 * Ein Anker, kein Nachbau: Die Beziehung muss AUFLÖSBAR sein, mehr nicht.
 * Ohne hinterlegte Datei-ID wird sie ohnehin nie geladen.
 */
if (! class_exists(ContextFile::class, false)) {
    class ContextFile extends Model
    {
        protected $table = 'context_files';

        protected $guarded = [];
    }
}
