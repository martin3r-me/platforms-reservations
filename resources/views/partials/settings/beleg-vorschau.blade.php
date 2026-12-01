{{-- Der Knopf zum Testbeleg.

     Steht an ZWEI Stellen: beim Beleg-Design, wo man das Aussehen einstellt,
     und bei der Bestellbestätigung, wo man den Absender waehlt. Beide Male
     ist es dasselbe PDF - der Gast bekommt es als Link in der Mail.

     Deshalb hier und nicht zweimal abgeschrieben: Sonst heisst derselbe Knopf
     nach der naechsten Aenderung an zwei Stellen verschieden. --}}
<x-nx-button :href="route('reservation.settings.receipt-preview')" target="_blank">
    @svg('heroicon-o-eye', 'w-4 h-4')
    <span>Testbeleg ansehen</span>
</x-nx-button>
