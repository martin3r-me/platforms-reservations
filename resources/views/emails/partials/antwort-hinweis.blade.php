{{-- Wie der Gast uns erreicht - in beiden Gast-Mails derselbe Satz.

     Vorher stand hier "bei Fragen antworten Sie bitte direkt auf diese
     Nachricht". Eine Antwort geht aber an den Postmark-Absender, und auf
     dessen Postfach hat das Haus meist keinen Zugriff - der Gast schrieb ins
     Leere und bekam nie eine Antwort.

     Ohne hinterlegte Kontaktadresse endet der Satz nach "automatisch
     erstellt": Jemanden zu bitten, NICHT zu antworten, ohne ihm zu sagen,
     wohin stattdessen, ist schlimmer als der alte Satz.

     Beide Faelle stehen ausgeschrieben, statt den Zusatz hinten anzuhaengen:
     Ein @if direkt hinter einem Wort ("erstellt@if") kompiliert Blade NICHT -
     es haelt das fuer eine Adresse und laesst es stehen. Das Ergebnis ist eine
     Vorlage, die mit "unexpected endif" stirbt.

     Erwartet $kontaktEmail - setzt GastMail fuer jede Vorlage. --}}
@php($kontakt = $kontaktEmail ?? null)
@if ($kontakt)
    Diese E-Mail wurde automatisch erstellt – bitte antworten Sie nicht direkt auf diese Nachricht. Bei Fragen erreichen Sie uns unter <a href="mailto:{{ $kontakt }}" style="color:inherit; text-decoration:underline;">{{ $kontakt }}</a>.
@else
    Diese E-Mail wurde automatisch erstellt.
@endif
