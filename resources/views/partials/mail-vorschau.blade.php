{{-- Rahmen um die Mail-Vorschau.

     Die Vorschau zeigt EINE Beispielbestellung - und die kann nicht alle
     Faelle zugleich sein. Am deutlichsten beim Bewirtungsbeleg: Den bekommt
     nur, wer im Checkout eine Firma angegeben hat. Wer das hier sieht und
     nicht weiss, dass es daran haengt, erwartet ihn in jeder Mail.

     Die Mail selbst steht in einem iframe, nicht in dieser Seite: Sie bringt
     ein eigenes <html> samt Hintergrundfarbe mit, und ineinandergeschoben
     faerbt das eine das andere ein. So sieht man sie genau so, wie sie im
     Postfach ankommt. --}}
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Vorschau: Bestellbestätigung</title>
    <style>
        body { margin: 0; background: #f3f4f6; font-family: Arial, Helvetica, sans-serif; color: #1f2937; }
        .pp-hinweis { max-width: 640px; margin: 24px auto 0; padding: 16px 20px; background: #fff; border: 1px solid #e5e7eb; border-left: 4px solid #285567; border-radius: 10px; }
        .pp-hinweis h1 { margin: 0 0 8px; font-size: 14px; color: #285567; }
        .pp-hinweis ul { margin: 0; padding-left: 18px; font-size: 13px; line-height: 1.6; color: #4b5563; }
        .pp-hinweis strong { color: #1f2937; }
        .pp-rahmen { display: block; width: 100%; max-width: 640px; margin: 8px auto 40px; height: 1400px; border: 0; }
    </style>
</head>
<body>
    <div class="pp-hinweis">
        <h1>Vorschau – diese Bestellung gibt es nicht</h1>
        <ul>
            <li><strong>Bewirtungsbeleg (PDF)</strong> steht hier immer, in echten Mails aber nur dann, wenn der Gast im Checkout eine <strong>Firma</strong> angegeben hat. Ohne Firma fehlt der Link.</li>
            <li>Die beiden Beleg-Links führen auf die Testbelege mit Ihren gespeicherten Einstellungen. <strong>Bestellung stornieren</strong> führt ins Leere – der Link gehört zu einer echten Bestellung.</li>
            <li>Die Adresse im Fuß kommt aus <strong>Kontaktadresse für Gastfragen</strong>; ohne Eintrag gilt die E-Mail aus den Rechnungsangaben.</li>
        </ul>
    </div>

    <iframe class="pp-rahmen" title="Bestellbestätigung" srcdoc="{{ $mail }}"></iframe>
</body>
</html>
