<x-ui-page>
    <x-slot name="navbar">
        <x-ui-page-navbar title="Artikel" icon="heroicon-o-rectangle-stack" />
    </x-slot>

    <x-slot name="actionbar">
        <x-ui-page-actionbar :breadcrumbs="[
            ['label' => 'PausePlus', 'href' => route('reservation.dashboard'), 'icon' => 'calendar-days'],
            ['label' => 'Artikel'],
        ]">
            {{-- Inline-Control (Filter) links neben der Navigation --}}
            <x-slot name="left">
                <div class="w-40">
                    <x-nx-input-select
                        name="approvalFilter"
                        size="sm"
                        :options="[
                            ['value' => 'draft', 'label' => 'Entwurf'],
                            ['value' => 'review', 'label' => 'In Prüfung'],
                            ['value' => 'approved', 'label' => 'Freigegeben'],
                        ]"
                        :nullable="true"
                        nullLabel="Alle Status"
                        wire:model.live="approvalFilter"
                    />
                </div>
            </x-slot>

            {{-- Seiten-Aktionen rechts gebündelt in EINEM Dropdown --}}
            <x-nx-dropdown label="Aktionen">
                @if (\Illuminate\Support\Facades\Route::has('reservation.menu.import'))
                    <x-nx-dropdown-item :href="route('reservation.menu.import')">
                        @svg('heroicon-o-arrow-up-tray', 'w-4 h-4')
                        <span>Import</span>
                    </x-nx-dropdown-item>
                @endif
                <x-nx-dropdown-item wire:click="openCategoryForm()">
                    @svg('heroicon-o-plus', 'w-4 h-4')
                    <span>Kategorie</span>
                </x-nx-dropdown-item>
            </x-nx-dropdown>
        </x-ui-page-actionbar>
    </x-slot>

    <x-ui-page-container width="contained">
    <div class="space-y-5" x-data="{ bild: { offen: false, src: '', name: '' } }">

    @include('reservation::partials.bild-lightbox')

    @if (session('menu_message'))
        <x-nx-callout variant="success">{{ session('menu_message') }}</x-nx-callout>
    @endif
    @if (session('menu_warning'))
        <x-nx-callout variant="warning">{{ session('menu_warning') }}</x-nx-callout>
    @endif
    @if (session('menu_error'))
        <x-nx-callout variant="danger">{{ session('menu_error') }}</x-nx-callout>
    @endif

    @if ($this->categories->isEmpty())
        <x-nx-card>
            <x-nx-empty icon="heroicon-o-rectangle-stack">
                <span class="text-sm font-medium text-[color:var(--nx-text)]">Noch keine Kategorien</span>
                <span class="mt-1 block">Lege zuerst eine Kategorie an, dann Artikel.</span>
            </x-nx-empty>
        </x-nx-card>
    @endif

    @foreach ($this->categories as $category)
        <x-nx-card flush wire:key="cat-{{ $category->id }}">
            <div class="flex items-center gap-2 border-b border-[color:var(--nx-line)] px-4 py-3">
                @svg('heroicon-o-tag', 'w-4 h-4 text-[color:var(--nx-muted)]')
                <h2 class="m-0 text-xs font-semibold text-[color:var(--nx-text)]">{{ $category->name }}</h2>
                <span class="text-xs tabular-nums text-[color:var(--nx-faint)]">{{ $category->menuItems->count() }}</span>
                <div class="ml-auto flex items-center gap-1">
                    <x-nx-button variant="primary" wire:click="openItemForm(null, {{ $category->id }})">
                        @svg('heroicon-o-plus', 'w-4 h-4')
                        <span>Artikel</span>
                    </x-nx-button>
                    <x-nx-button wire:click="openBundleForm({{ $category->id }})" title="Mehrere Artikel zu einem Preis">
                        @svg('heroicon-o-plus', 'w-4 h-4')
                        <span>Bundle</span>
                    </x-nx-button>
                    <x-nx-button icon variant="ghost" wire:click="openCategoryForm({{ $category->id }})" title="Kategorie bearbeiten">
                        @svg('heroicon-o-pencil', 'w-4 h-4')
                    </x-nx-button>
                    <button type="button" wire:click="deleteCategory({{ $category->id }})" wire:confirm="Kategorie wirklich löschen?" title="Löschen"
                        class="inline-flex h-8 w-8 items-center justify-center rounded-[6px] text-[color:var(--nx-danger)] transition-colors hover:bg-[rgba(224,49,49,.08)]">
                        @svg('heroicon-o-trash', 'w-4 h-4')
                    </button>
                </div>
            </div>

            <div>
                @foreach ($category->menuItems as $item)
                    <div wire:key="item-{{ $item->id }}" class="group flex items-center border-b border-[color:var(--nx-line)] px-4 py-2.5 transition-colors last:border-0 hover:bg-[color:var(--nx-hover)]">
                        @if ($item->image_context_file_id && $item->imageFile)
                            {{-- Gross ansehen: In 48 Pixeln sieht man nicht, ob das
                                 richtige Gericht drauf ist und ob der Anschnitt sitzt.
                                 Genau die Frage steht vor einer Freigabe an.
                                 medium_1_1 statt der Vorschau - das ist die Groesse,
                                 wegen der man ueberhaupt klickt. --}}
                            <button type="button"
                                    class="pp-bild-knopf mr-3 h-12 w-12 shrink-0"
                                    @click="bild = { offen: true, src: @js($item->imageUrl('medium_1_1')), name: @js($item->name) }"
                                    aria-label="Bild von {{ $item->name }} gross ansehen">
                                <img src="{{ $item->imageUrl('thumbnail_1_1') }}" alt=""
                                     class="h-12 w-12 object-cover" />
                                <span class="pp-bild-lupe">@svg('heroicon-o-magnifying-glass-plus', 'w-5 h-5')</span>
                            </button>
                        @else
                            <div class="mr-3 flex h-12 w-12 shrink-0 items-center justify-center rounded-[8px] bg-[color:var(--nx-bg)] text-[color:var(--nx-faint)]">
                                @svg('heroicon-o-photo', 'w-5 h-5 opacity-40')
                            </div>
                        @endif
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="text-sm font-medium text-[color:var(--nx-text)]">{{ $item->name }}</span>
                                @if ($item->portion_size)
                                    <span class="text-xs text-[color:var(--nx-muted)]">{{ $item->portion_size }}</span>
                                @endif

                                {{-- Freigabe nur zeigen, wenn der Artikel NICHT freigegeben ist.
                                     "Freigegeben" stand auf fast jeder Zeile, war grün wie die
                                     Ernährungs-Badges (zwei verschiedene Informationsarten, gleiche
                                     Optik) und doppelt zum Knopf "Zurückziehen" daneben.
                                     Ohne Badge = für Gäste sichtbar. --}}
                                @php
                                    [$approvalLabel, $approvalVariant] = [
                                        'draft'  => ['Entwurf', 'neutral'],
                                        'review' => ['In Prüfung', 'warning'],
                                    ][$item->approval_status] ?? [null, null];
                                @endphp
                                @if ($approvalLabel)
                                    <x-nx-badge :variant="$approvalVariant">{{ $approvalLabel }}</x-nx-badge>
                                @endif

                                @if ($item->is_bundle)
                                    <x-nx-badge variant="info">Bundle</x-nx-badge>
                                @endif

                                {{-- Grün steht jetzt eindeutig für Ernährung. Vegan schließt
                                     vegetarisch ein, deshalb nur ein Badge. --}}
                                @if ($item->is_vegan)
                                    <x-nx-badge variant="success">Vegan</x-nx-badge>
                                @elseif ($item->is_vegetarian)
                                    <x-nx-badge variant="success">Vegetarisch</x-nx-badge>
                                @endif

                                {{-- Einschränkung, kein Merkmal: warnend statt informativ. --}}
                                @if ($item->min_age)
                                    <x-nx-badge variant="warning">{{ $item->min_age->label() }}</x-nx-badge>
                                @elseif ($item->is_alcoholic)
                                    <x-nx-badge variant="warning">18+</x-nx-badge>
                                @endif
                                @if (!$item->available)
                                    <x-nx-badge>Nicht verfügbar</x-nx-badge>
                                @endif
                            </div>
                            @if ($item->description)
                                <p class="m-0 mt-0.5 text-xs text-[color:var(--nx-muted)]">{{ $item->description }}</p>
                            @endif
                            @if ($item->allergens->isNotEmpty() || $item->additives->isNotEmpty())
                                <p class="m-0 mt-0.5 text-[11px] text-[color:var(--nx-faint)]">
                                    {{ $item->allergens->pluck('code')->merge($item->additives->pluck('code'))->filter()->map(fn ($c) => "($c)")->implode(' ') }}
                                </p>
                            @endif
                        </div>
                        <div class="ml-4 flex shrink-0 items-center justify-end gap-1">
                            <span class="mr-2 whitespace-nowrap text-sm font-semibold tabular-nums text-[color:var(--nx-text)]">
                                {{ number_format($item->price, 2, ',', '.') }} €
                            </span>

                            {{-- Freigabe-Workflow bleibt sichtbar (Kernaktion) --}}
                            @if ($item->approval_status === \Platform\Reservation\Models\MenuItem::APPROVAL_DRAFT)
                                {{-- Ist die Vier-Augen-Pflicht aus, gibt es keine Prüfung, auf
                                     die man etwas schicken könnte: Der Entwurf wird in einem
                                     Schritt frei. "Zur Prüfung" versprach dort einen Vorgang,
                                     den die Einstellung gerade abgeschaltet hat - und verlangte
                                     danach einen zweiten Klick derselben Person. --}}
                                @if ($this->vierAugenPflicht)
                                    <x-nx-button wire:click="submitItemForReview({{ $item->id }})">Zur Prüfung</x-nx-button>
                                @else
                                    <x-nx-button variant="primary" wire:click="freigebenDirekt({{ $item->id }})">Freigeben</x-nx-button>
                                @endif
                            @elseif ($item->approval_status === \Platform\Reservation\Models\MenuItem::APPROVAL_REVIEW)
                                <x-nx-button variant="primary" wire:click="approveItem({{ $item->id }})">Freigeben</x-nx-button>
                                {{-- Ohne diesen Knopf ist "In Prüfung" eine Sackgasse: Wer allein
                                     pflegt, darf die eigene Einreichung nicht freigeben und hatte
                                     keinen Weg zurück. Zurückziehen darf man die eigene Einreichung
                                     immer - das umgeht keine Prüfung, es beendet sie. --}}
                                <x-nx-button wire:click="resetItemApproval({{ $item->id }})" wire:confirm="Prüfung zurückziehen? Der Artikel geht zurück auf Entwurf.">Zurückziehen</x-nx-button>
                            @elseif ($item->approval_status === \Platform\Reservation\Models\MenuItem::APPROVAL_APPROVED)
                                <x-nx-button wire:click="resetItemApproval({{ $item->id }})" wire:confirm="Freigabe zurückziehen?">Zurückziehen</x-nx-button>
                            @endif

                            {{-- Sekundär: erscheint beim Hover --}}
                            <div class="flex items-center gap-0.5 opacity-0 transition-opacity group-hover:opacity-100 focus-within:opacity-100">
                                <x-nx-button icon variant="ghost" wire:click="openItemForm({{ $item->id }})" title="Bearbeiten">
                                    @svg('heroicon-o-pencil', 'w-4 h-4')
                                </x-nx-button>
                                <button type="button" wire:click="deleteItem({{ $item->id }})" wire:confirm="Artikel wirklich löschen?" title="Löschen"
                                    class="inline-flex h-8 w-8 items-center justify-center rounded-[6px] text-[color:var(--nx-danger)] transition-colors hover:bg-[rgba(224,49,49,.08)]">
                                    @svg('heroicon-o-trash', 'w-4 h-4')
                                </button>
                            </div>
                        </div>
                    </div>
                @endforeach

                @if ($category->menuItems->isEmpty())
                    <x-nx-empty icon="heroicon-o-inbox">{{ $approvalFilter !== '' ? 'Keine Artikel mit diesem Status.' : 'Keine Artikel vorhanden.' }}</x-nx-empty>
                @endif
            </div>
        </x-nx-card>
    @endforeach

    {{-- Kategorie-Modal --}}
    <x-nx-modal size="sm" wire:model="showCategoryForm">
        <x-slot name="header">
            <h3 class="m-0 text-base font-semibold leading-tight text-[color:var(--nx-text)]">
                {{ $editingCategoryId ? 'Kategorie bearbeiten' : 'Neue Kategorie' }}
            </h3>
        </x-slot>

        <div class="space-y-3">
            <x-nx-input-text name="categoryName" label="Name" wire:model="categoryName" required errorKey="categoryName" />
            <x-nx-input-textarea name="categoryDescription" label="Beschreibung" wire:model="categoryDescription" rows="2" />

            {{-- Kategoriebild (16:9) --}}
            <div>
                <label class="mb-1 block text-xs font-medium text-[color:var(--nx-text)]">Bild (16:9)</label>
                @php $editingCategory = $editingCategoryId ? $this->categories->firstWhere('id', $editingCategoryId) : null; @endphp
                @if ($categoryImage)
                    <img src="{{ $categoryImage->temporaryUrl() }}" alt="" class="mb-2 aspect-video w-full rounded-lg object-cover" />
                @elseif ($editingCategory?->image_context_file_id && $editingCategory->imageFile)
                    <div class="relative mb-2">
                        <img src="{{ $editingCategory->imageUrl('medium_16_9') }}" alt="" class="aspect-video w-full rounded-lg object-cover" />
                        <button wire:click="removeCategoryImage" type="button"
                            class="absolute right-2 top-2 rounded bg-black/60 px-2 py-1 text-xs text-white hover:bg-black/80">Entfernen</button>
                    </div>
                @endif
                @include('reservation::partials.datei-upload', [
                    'model' => 'categoryImage',
                    'hint'  => '16:9 empfohlen · JPG, PNG oder WebP · max. 20 MB.',
                ])
            </div>
        </div>

        <x-slot name="footer">
            {{-- Waehrend gespeichert wird, sind die Knöpfe aus: Ein Bild wird
                 beim Hochladen nach WebP umgerechnet, das dauert spürbar - und
                 ein zweiter Klick in dieser Zeit legte den Eintrag früher ein
                 zweites Mal an. --}}
            <span wire:loading.flex wire:target="saveCategory, categoryImage" class="mr-auto items-center gap-1.5 text-xs text-[color:var(--nx-muted)]">
                @svg('heroicon-o-arrow-path', 'w-3.5 h-3.5 animate-spin')
                Wird gespeichert…
            </span>
            <x-nx-button wire:click="$set('showCategoryForm', false)">Abbrechen</x-nx-button>
            <x-nx-button variant="primary" wire:click="saveCategory" wire:loading.attr="disabled" wire:loading.class="opacity-50 pointer-events-none" wire:target="saveCategory, categoryImage">Speichern</x-nx-button>
        </x-slot>
    </x-nx-modal>

    {{-- Produkt-Modal --}}
    <x-nx-modal size="md" wire:model="showItemForm">
        <x-slot name="header">
            <h3 class="m-0 text-base font-semibold leading-tight text-[color:var(--nx-text)]">
                @if ($itemIsBundle)
                    {{ $editingItemId ? 'Bundle bearbeiten' : 'Neues Bundle' }}
                @else
                    {{ $editingItemId ? 'Artikel bearbeiten' : 'Neuer Artikel' }}
                @endif
            </h3>
            <p class="m-0 mt-1 text-xs text-[color:var(--nx-muted)]">
                @if ($itemIsBundle)
                    Preis = Bundle-Preis. Allergene, Alkohol und Altersgrenze ergeben sich aus den Bestandteilen.
                @else
                    Keine Pflichtfelder bei Allergenen/MwSt – Verantwortung beim Bearbeiter
                @endif
            </p>
        </x-slot>

        <div class="space-y-4" x-data x-on:menu-item-form-reset.window="$nextTick(() => $refs.itemName?.querySelector('input')?.focus())">
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <x-nx-input-select
                        name="itemCategoryId"
                        label="Kategorie"
                        :options="$this->categories"
                        optionValue="id"
                        optionLabel="name"
                        wire:model="itemCategoryId"
                        errorKey="itemCategoryId"
                    />
                </div>
                {{-- Nicht beim Bundle: die Standzeit bleibt am einzelnen Artikel.
                     Brezel und Bier haben verschiedene Standzeiten und stehen
                     auf dem Küchenzettel getrennt – eine Standzeit am Bundle
                     hätte keinen Ort, an dem sie gelesen würde. --}}
                @unless ($itemIsBundle)
                    <div class="sm:col-span-2">
                        <x-nx-input-select
                            name="itemHoldingClassId"
                            label="Standzeit / Zeitkritikalität"
                            :options="$this->holdingClasses"
                            optionValue="id"
                            optionLabel="name"
                            :nullable="true"
                            nullLabel="— keine —"
                            wire:model="itemHoldingClassId"
                            errorKey="itemHoldingClassId"
                        />
                        @if ($this->holdingClasses->isEmpty())
                            <p class="mt-1 text-[11px] text-[color:var(--nx-muted)]">Noch keine Stufen angelegt – unter <a href="{{ route('reservation.settings.holding-classes') }}" class="underline" wire:navigate>Einstellungen → Standzeit-Klassen</a>.</p>
                        @endif
                    </div>
                @endunless
                <div class="sm:col-span-2" x-ref="itemName">
                    <x-nx-input-text name="itemName" label="Name" wire:model="itemName" required errorKey="itemName" />
                </div>
                <div class="sm:col-span-2">
                    <x-nx-input-textarea name="itemDescription" label="Beschreibung" wire:model="itemDescription" rows="2" />
                </div>
                <div class="sm:col-span-2">
                    <x-nx-input-text name="itemPortionSize" label="Portionsgröße" wire:model="itemPortionSize" placeholder="z.B. 0,2 l · 0,5 l · 250 g" errorKey="itemPortionSize" />
                </div>
                {{-- Beim Bundle gibt es keinen eigenen Steuersatz: abgerechnet wird
                     mit den Sätzen der enthaltenen Artikel, auf die der Bundle-Preis
                     beim Bestellen verteilt wird. Statt eines Feldes, das eine Wahl
                     ohne Wirkung vortäuscht, steht der Hinweis klein unter dem Preis –
                     wie die übrigen Hinweise in diesem Formular. --}}
                <div>
                    <x-nx-input-number name="itemPrice"
                        :label="$itemIsBundle ? 'Bundle-Preis (€)' : 'Preis (€)'"
                        step="0.01" min="0" wire:model="itemPrice" required errorKey="itemPrice" />
                    @if ($itemIsBundle)
                        <p class="mt-1 text-[11px] text-[color:var(--nx-muted)]">
                            Die MwSt. wird je enthaltenem Artikel herangezogen – der Bundle-Preis
                            wird beim Bestellen proportional aufgeteilt.
                        </p>
                    @endif
                </div>

                @unless ($itemIsBundle)
                    <x-nx-input-select
                        name="itemTaxRate"
                        label="MwSt. (%)"
                        :options="[
                            ['value' => '7.00', 'label' => '7 %'],
                            ['value' => '19.00', 'label' => '19 %'],
                            ['value' => '0.00', 'label' => '0 %'],
                        ]"
                        wire:model="itemTaxRate"
                    />
                @endunless
            </div>

            {{-- Produktbild (1:1) --}}
            <div>
                <label class="mb-1 block text-xs font-medium text-[color:var(--nx-text)]">Produktbild (quadratisch)</label>
                @php $editingItem = $editingItemId ? \Platform\Reservation\Models\MenuItem::with('imageFile.variants')->find($editingItemId) : null; @endphp
                <div class="flex items-start gap-3">
                    @if ($itemImage)
                        <img src="{{ $itemImage->temporaryUrl() }}" alt="" class="h-20 w-20 shrink-0 rounded-lg object-cover" />
                    @elseif ($editingItem?->image_context_file_id && $editingItem->imageFile)
                        <div class="relative shrink-0">
                            <img src="{{ $editingItem->imageUrl('thumbnail_1_1') }}" alt="" class="h-20 w-20 rounded-lg object-cover" />
                            <button wire:click="removeItemImage" type="button"
                                class="absolute -right-1 -top-1 rounded-full bg-black/60 px-1.5 text-xs text-white hover:bg-black/80">✕</button>
                        </div>
                    @endif
                    <div class="flex-1">
                        @include('reservation::partials.datei-upload', [
                            'model' => 'itemImage',
                            'hint'  => 'JPG, PNG oder WebP · max. 20 MB (keine HEIC-Fotos vom iPhone).',
                        ])
                    </div>
                </div>
            </div>

            {{-- Bundle. Kein Umschalter mehr: wer "+ Bundle" wählt, hat sich
                 entschieden – ein Haken, der ohnehin gesetzt ist, ist nur eine
                 Frage ohne Antwortmöglichkeit. --}}
            @if ($itemIsBundle)
                @php $preview = $this->bundlePreview; @endphp
                <div class="rounded-[8px] border border-[color:var(--nx-line)] p-3">
                    <h4 class="m-0 text-[10px] font-semibold uppercase tracking-wider text-[color:var(--nx-muted)]">Artikel im Bundle</h4>

                    <p class="mt-1 text-[11px] text-[color:var(--nx-muted)]">
                        Der Preis oben ist der <strong>Bundle-Preis</strong>. Beim Bestellen wird er proportional
                        auf die enthaltenen Artikel verteilt, damit die Mehrwertsteuer je Satz korrekt ausgewiesen wird.
                        Allergene, Alkohol und Altersgrenze ergeben sich aus ihnen.
                    </p>

                    {{-- Gewählte Bestandteile --}}
                    <div class="mt-3 space-y-1">
                        {{-- $part statt $component: "component" ist in Blade belegt –
                             innerhalb einer Komponente steht dort die Instanz selbst,
                             die Schleifenvariable wurde überschrieben. --}}
                        @forelse ($this->chosenComponents as $part)
                            <div wire:key="comp-{{ $part->id }}"
                                class="flex items-center gap-2 rounded-[6px] border border-[color:var(--nx-line)] px-2 py-1.5">
                                <span class="min-w-0 flex-1 truncate text-sm text-[color:var(--nx-text)]">{{ $part->name }}</span>
                                <span class="whitespace-nowrap text-[11px] tabular-nums text-[color:var(--nx-muted)]">
                                    {{ number_format($part->price, 2, ',', '.') }} € · {{ rtrim(rtrim(number_format($part->tax_rate, 2, ',', '.'), '0'), ',') }} %
                                </span>
                                <div class="w-16 shrink-0">
                                    <x-nx-input-number name="qty-{{ $part->id }}" label="" size="sm" min="1" max="99"
                                        :value="$itemComponents[$part->id] ?? 1"
                                        wire:change="setComponentQuantity({{ $part->id }}, $event.target.value)" />
                                </div>
                                <x-nx-button icon variant="ghost" wire:click="removeComponent({{ $part->id }})" title="Entfernen">
                                    @svg('heroicon-o-x-mark', 'w-4 h-4')
                                </x-nx-button>
                            </div>
                        @empty
                            <p class="m-0 text-[11px] text-[color:var(--nx-muted)]">Noch kein Artikel gewählt.</p>
                        @endforelse
                        @error('itemComponents') <p class="m-0 text-xs text-[color:var(--nx-danger)]">{{ $message }}</p> @enderror
                    </div>

                    {{-- Artikel hinzufügen: Suchfeld und Liste stehen fest im Fluss,
                         nicht als aufklappendes Dropdown – ein absolut positioniertes
                         Panel wurde vom unteren Modal-Rand abgeschnitten.

                         Gefiltert wird SERVERSEITIG und begrenzt: alle Artikel zu
                         laden und clientseitig zu verstecken hieße bei großem
                         Sortiment hunderte Zeilen und Bildanfragen je Öffnung. --}}
                    <div class="mt-3">
                        <label class="mb-1 block text-xs font-medium text-[color:var(--nx-text)]">Artikel hinzufügen</label>

                        <div class="relative">
                            <span class="pointer-events-none absolute left-2 top-1/2 -translate-y-1/2 text-[color:var(--nx-muted)]">
                                @svg('heroicon-o-magnifying-glass', 'w-4 h-4')
                            </span>
                            <input wire:model.live.debounce.300ms="componentSearch" type="text" placeholder="Artikel suchen…"
                                class="w-full rounded-[6px] border border-[color:var(--nx-line-strong)] bg-[color:var(--nx-surface)] py-1.5 pl-8 pr-8 text-sm text-[color:var(--nx-text)] focus:border-[color:var(--nx-accent)] focus:outline-none focus:ring-1 focus:ring-[color:var(--nx-accent)]" />
                            <span wire:loading wire:target="componentSearch"
                                class="absolute right-2 top-1/2 -translate-y-1/2 text-[color:var(--nx-muted)]">
                                @svg('heroicon-o-arrow-path', 'w-4 h-4 animate-spin')
                            </span>
                        </div>

                        <div class="mt-1 max-h-52 overflow-auto rounded-[6px] border border-[color:var(--nx-line)]">
                            @forelse ($this->componentCandidates->take(\Platform\Reservation\Livewire\MenuManager::COMPONENT_LIMIT) as $cand)
                                <button type="button" wire:click="addComponent({{ $cand->id }})" wire:key="cand-{{ $cand->id }}"
                                    class="flex w-full items-center gap-2 border-b border-[color:var(--nx-line)] px-2 py-1.5 text-left last:border-0 hover:bg-[color:var(--nx-hover)]">
                                    @if ($cand->image_context_file_id && $cand->imageFile)
                                        <img src="{{ $cand->imageUrl('thumbnail_1_1') }}" alt=""
                                            class="h-8 w-8 shrink-0 rounded-[6px] object-cover" />
                                    @else
                                        <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-[6px] bg-[color:var(--nx-bg)] text-[color:var(--nx-faint)]">
                                            @svg('heroicon-o-photo', 'w-4 h-4 opacity-40')
                                        </div>
                                    @endif
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate text-sm text-[color:var(--nx-text)]">{{ $cand->name }}</span>
                                        @if ($cand->portion_size)
                                            <span class="block text-[11px] text-[color:var(--nx-muted)]">{{ $cand->portion_size }}</span>
                                        @endif
                                    </span>
                                    <span class="whitespace-nowrap text-[11px] tabular-nums text-[color:var(--nx-muted)]">
                                        {{ number_format($cand->price, 2, ',', '.') }} € · {{ rtrim(rtrim(number_format($cand->tax_rate, 2, ',', '.'), '0'), ',') }} %
                                    </span>
                                </button>
                            @empty
                                <p class="m-0 px-3 py-2 text-xs text-[color:var(--nx-muted)]">
                                    @if (trim($componentSearch) !== '')
                                        Kein Artikel gefunden.
                                    @else
                                        Keine weiteren Artikel verfügbar. Ein Bundle kann keine Bundles enthalten.
                                    @endif
                                </p>
                            @endforelse
                        </div>

                        @if ($this->moreComponentsAvailable)
                            <p class="mt-1 text-[11px] text-[color:var(--nx-muted)]">
                                Es gibt weitere Treffer – bitte die Suche eingrenzen.
                            </p>
                        @endif
                    </div>

                    {{-- Vorschau: was der Gast sehen wird --}}
                    @if ($this->chosenComponents->isNotEmpty())
                        <div class="mt-3 rounded-[6px] bg-[color:var(--nx-hover)] px-2.5 py-2 text-[11px] leading-relaxed text-[color:var(--nx-muted)]">
                            Einzeln <span class="tabular-nums">{{ number_format($preview['reference_price'], 2, ',', '.') }} €</span>
                            @if ($preview['saving'] > 0)
                                · Ersparnis <span class="tabular-nums text-[color:var(--nx-text)]">{{ number_format($preview['saving'], 2, ',', '.') }} €</span>
                            @endif
                            @if ($preview['allergens']) <br>Allergene: {{ $preview['allergens'] }} @endif
                            @if ($preview['min_age']) <br>Altersgrenze: {{ $preview['min_age'] }}+ @elseif ($preview['alcoholic']) <br>enthält Alkohol @endif
                        </div>

                        {{-- Ein Bundle ohne Preisvorteil ist fachlich meist ein
                             Versehen. Es wird aber nur gewarnt, nicht blockiert –
                             es kann gewollt sein, etwa bei einem Bundle, das vor
                             allem die Bestellung vereinfacht. --}}
                        @if ($preview['reference_price'] > 0 && $preview['saving'] <= 0)
                            <div class="mt-2">
                                <x-nx-callout variant="warning">
                                    @if ($preview['saving'] < 0)
                                        Das Bundle ist <strong>teurer</strong> als die Artikel einzeln
                                        ({{ number_format($preview['reference_price'], 2, ',', '.') }} € einzeln gegenüber
                                        {{ number_format($preview['price'], 2, ',', '.') }} € als Bundle).
                                    @else
                                        Das Bundle kostet genauso viel wie die Artikel einzeln – es entsteht
                                        <strong>kein Preisvorteil</strong>.
                                    @endif
                                    Speichern ist trotzdem möglich.
                                </x-nx-callout>
                            </div>
                        @endif
                    @endif
                </div>
            @endif

            {{-- Eigenschaften. Beim Bundle nur "Verfügbar": Ernährung, Alkohol,
                 Koffein und Altersgrenze werden aus den Bestandteilen abgeleitet.
                 Leere Felder anzubieten lädt nur zu falschen Eingaben ein. --}}
            <div class="flex flex-wrap gap-x-5 gap-y-2">
                @foreach ($itemIsBundle
                    ? ['itemAvailable' => 'Verfügbar']
                    : [
                        'itemAvailable'  => 'Verfügbar',
                        'itemVegetarian' => 'Vegetarisch',
                        'itemVegan'      => 'Vegan',
                        'itemAlcoholic'  => 'Alkoholisch',
                        'itemCaffeinated' => 'Koffeinhaltig',
                    ] as $prop => $label)
                    <x-nx-input-checkbox wire:model.live="{{ $prop }}" :label="$label" wire:key="prop-{{ $prop }}" />
                @endforeach
            </div>

            @unless ($itemIsBundle)
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    {{-- Altersgrenze --}}
                    <x-nx-input-select
                        name="itemMinAge"
                        label="Altersgrenze (Jugendschutz)"
                        :options="[
                            ['value' => '', 'label' => 'Keine'],
                            ['value' => '16', 'label' => '16+ (Bier, Wein, Sekt)'],
                            ['value' => '18', 'label' => '18+ (Spirituosen)'],
                        ]"
                        wire:model="itemMinAge"
                        errorKey="itemMinAge"
                    />

                    {{-- Koffeingehalt (nur wenn koffeinhaltig) --}}
                    @if ($itemCaffeinated)
                        <x-nx-input-number name="itemCaffeineMg" label="Koffeingehalt (mg/100 ml)" step="0.1" min="0" wire:model="itemCaffeineMg" placeholder="z. B. 32,0" errorKey="itemCaffeineMg" />
                    @endif
                </div>
            @endunless

            {{-- Allergene und Zusatzstoffe werden beim Bundle NICHT gepflegt,
                 sondern aus den Bestandteilen abgeleitet. Eine leere Auswahl
                 anzubieten lädt dazu ein, sie doppelt und abweichend zu pflegen. --}}
            @unless ($itemIsBundle)
                {{-- Allergene --}}
                <div>
                    <label class="mb-1 block text-xs font-medium text-[color:var(--nx-text)]">Allergene</label>
                    @include('reservation::partials.tag-select', [
                        'options'     => $this->allergens,
                        'selected'    => $itemAllergenIds,
                        'toggle'      => 'toggleAllergen',
                        'accent'      => 'warning',
                        'placeholder' => 'Allergene auswählen…',
                        'key'         => 'allergens',
                    ])
                </div>

                {{-- Zusatzstoffe --}}
                <div>
                    <label class="mb-1 block text-xs font-medium text-[color:var(--nx-text)]">Zusatzstoffe</label>
                    @include('reservation::partials.tag-select', [
                        'options'     => $this->additives,
                        'selected'    => $itemAdditiveIds,
                        'toggle'      => 'toggleAdditive',
                        'accent'      => 'info',
                        'placeholder' => 'Zusatzstoffe auswählen…',
                        'key'         => 'additives',
                    ])
                </div>
            @endunless
        </div>

        <x-slot name="footer">
            {{-- Waehrend gespeichert wird, sind die Knöpfe aus: Ein Bild wird
                 beim Hochladen nach WebP umgerechnet, das dauert spürbar - und
                 ein zweiter Klick in dieser Zeit legte den Eintrag früher ein
                 zweites Mal an. --}}
            <span wire:loading.flex wire:target="saveItem, itemImage" class="mr-auto items-center gap-1.5 text-xs text-[color:var(--nx-muted)]">
                @svg('heroicon-o-arrow-path', 'w-3.5 h-3.5 animate-spin')
                Wird gespeichert…
            </span>
            <x-nx-button wire:click="$set('showItemForm', false)">Abbrechen</x-nx-button>
            @unless ($editingItemId)
                <x-nx-button wire:click="saveItem(true)" wire:loading.attr="disabled" wire:loading.class="opacity-50 pointer-events-none" wire:target="saveItem, itemImage">Speichern &amp; Neu</x-nx-button>
            @endunless
            <x-nx-button variant="primary" wire:click="saveItem" wire:loading.attr="disabled" wire:loading.class="opacity-50 pointer-events-none" wire:target="saveItem, itemImage">Speichern</x-nx-button>
        </x-slot>
    </x-nx-modal>

    </div>
    </x-ui-page-container>
</x-ui-page>
