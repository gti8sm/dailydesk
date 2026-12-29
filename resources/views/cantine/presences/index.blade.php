@extends('layouts.app')

@section('title', 'Cantine - Présences')

@section('content')
<div class="max-w-7xl mx-auto px-2 sm:px-4 lg:px-8">

    <!-- Header -->
    <div class="mb-4 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-3">
        <div>
            <h1 class="text-2xl sm:text-3xl font-bold text-gray-900">
                <i class="fas fa-utensils text-green-600 mr-2"></i>
                Cantine
            </h1>
            <p class="mt-1 text-xs sm:text-sm text-gray-600">
                Les enfants inscrits sont pré-cochés présents — cliquez pour marquer absent
            </p>
        </div>
        <div class="flex gap-2 w-full sm:w-auto flex-wrap sm:flex-nowrap">
            <a href="{{ route('cantine.events.create') }}"
               class="px-4 py-3 bg-orange-100 text-orange-700 rounded-lg hover:bg-orange-200 font-medium transition-colors flex items-center">
                <i class="fas fa-exclamation-triangle mr-2"></i>
                <span class="hidden sm:inline">Signaler</span>
            </a>
            <a href="{{ route('cantine.events.index') }}"
               class="px-4 py-3 bg-green-100 text-green-700 rounded-lg hover:bg-green-200 font-medium transition-colors flex items-center">
                <i class="fas fa-list mr-2"></i>
                <span class="hidden sm:inline">Événements</span>
            </a>
            @hasrole('admin_mairie')
            <a href="{{ route('cantine.reports.monthly') }}"
               class="px-4 py-3 bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200 font-medium transition-colors flex items-center">
                <i class="fas fa-chart-bar mr-2"></i>
                <span class="hidden sm:inline">Rapport</span>
            </a>
            @endhasrole
            <select id="meal-type-selector" class="text-lg px-4 py-3 rounded-lg border-2 border-gray-300 shadow-sm focus:border-green-500 focus:ring-green-500">
                <option value="lunch" {{ $mealType === 'lunch' ? 'selected' : '' }}>Déjeuner</option>
                @if(\App\Models\Setting::get('cantine_enable_snack', false))
                <option value="snack" {{ $mealType === 'snack' ? 'selected' : '' }}>Goûter</option>
                @endif
            </select>
            <input type="date" id="date-selector" value="{{ $date }}"
                   class="text-lg px-4 py-3 rounded-lg border-2 border-gray-300 shadow-sm focus:border-green-500 focus:ring-green-500">
        </div>
    </div>

    <!-- Bandeau fermeture (férié / vacances / week-end) -->
    @if($closure)
    <div class="mb-4 bg-orange-100 border-l-4 border-orange-500 text-orange-800 px-4 py-3 rounded-lg flex items-center gap-3">
        <i class="fas fa-calendar-xmark text-xl"></i>
        <div>
            <p class="font-semibold">Cantine fermée — {{ $closure->label }}</p>
            <p class="text-sm">Aucun repas n'est comptabilisé ce jour (du {{ $closure->starts_on->format('d/m/Y') }} au {{ $closure->ends_on->format('d/m/Y') }}).</p>
        </div>
    </div>
    @elseif($isWeekend)
    <div class="mb-4 bg-gray-100 border-l-4 border-gray-400 text-gray-700 px-4 py-3 rounded-lg flex items-center gap-3">
        <i class="fas fa-calendar-xmark text-xl"></i>
        <div>
            <p class="font-semibold">Week-end — pas de service de cantine</p>
            <p class="text-sm">Aucun repas n'est comptabilisé ce jour.</p>
        </div>
    </div>
    @endif

    <!-- Stats rapides -->
    <div class="mb-4 grid grid-cols-3 gap-3">
        <div class="bg-white shadow rounded-lg p-3 text-center">
            <p class="text-2xl font-bold text-green-600">{{ $presences->where('is_present', true)->count() }}</p>
            <p class="text-xs text-gray-500">Présents</p>
        </div>
        <div class="bg-white shadow rounded-lg p-3 text-center">
            <p class="text-2xl font-bold text-red-500">{{ $presences->where('is_present', false)->count() }}</p>
            <p class="text-xs text-gray-500">Absents</p>
        </div>
        <div class="bg-white shadow rounded-lg p-3 text-center">
            <p class="text-2xl font-bold text-gray-700">{{ $subscribedCount }}</p>
            <p class="text-xs text-gray-500">Inscrits</p>
        </div>
    </div>

    <!-- Recherche enfant (filtre live, collante au défilement) -->
    <div class="sticky top-0 z-20 -mx-2 sm:mx-0 px-2 sm:px-0 py-2 bg-gray-50/95 backdrop-blur border-b border-gray-200">
        <div class="relative">
            <i class="fas fa-search absolute left-4 top-1/2 -translate-y-1/2 text-gray-400"></i>
            <input type="text" id="child-search" autocomplete="off" spellcheck="false" enterkeyhint="search"
                   placeholder="Rechercher un enfant (prénom, nom, classe)…"
                   oninput="filterCantineChildren(this.value)"
                   class="w-full pl-12 pr-24 py-3.5 text-lg rounded-xl border-2 border-gray-300 shadow-sm focus:border-green-500 focus:ring-green-500 bg-white">
            <div class="absolute right-3 top-1/2 -translate-y-1/2 flex items-center gap-2">
                <span id="child-search-count" class="hidden text-xs font-semibold text-gray-500 bg-gray-100 px-2.5 py-1 rounded-full whitespace-nowrap"></span>
                <button type="button" id="child-search-clear" onclick="clearChildSearch()" style="display:none"
                        class="w-8 h-8 flex items-center justify-center rounded-full bg-gray-200 hover:bg-gray-300 text-gray-600 text-lg leading-none"
                        aria-label="Effacer la recherche">&times;</button>
            </div>
        </div>
    </div>

    <!-- Liste par classe -->
    <div class="space-y-4 mt-4" id="cantine-class-list">
        @foreach($groupedChildren as $className => $classChildren)
        <div class="bg-white shadow-lg rounded-xl overflow-hidden" data-class-card>
            <div class="px-5 py-3 bg-gradient-to-r from-green-600 to-green-500 text-white flex items-center justify-between">
                <h3 class="text-lg font-bold">
                    <i class="fas fa-school mr-2"></i>{{ $className }}
                </h3>
                <span class="text-sm bg-white/20 px-3 py-1 rounded-full">
                    {{ $classChildren->count() }} enfant{{ $classChildren->count() > 1 ? 's' : '' }}
                </span>
            </div>
            <div class="p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2">
                @foreach($classChildren as $child)
                @php
                    $presence = $presenceByChildId->get($child->id);
                    $isPresent = $presence && $presence->is_present;
                    $notEnrolled = !$child->cantine_subscribed && !$presence;
                    $searchIndex = mb_strtolower($child->full_name . ' ' . $className . ' ' . $child->family?->family_name, 'UTF-8');
                @endphp
                <div data-child-row data-search="{{ \Illuminate\Support\Str::ascii($searchIndex) }}"
                     class="rounded-xl border-2 transition-all {{ $isPresent ? 'border-green-300 bg-green-50' : ($presence ? 'border-red-200 bg-red-50' : ($child->cantine_subscribed ? 'border-red-200 bg-red-50' : 'border-gray-200 bg-gray-50')) }} {{ ($child->allergies || $child->dietary_restrictions) ? 'ring-1 ring-red-200' : '' }}"
                     x-data="{ showDetails: false }">
                    <div class="p-3 flex items-center justify-between">
                        <div class="flex items-center gap-2 min-w-0 flex-1">
                            <div class="rounded-full w-9 h-9 flex items-center justify-center font-bold text-sm flex-shrink-0 {{ $isPresent ? 'bg-green-200 text-green-800' : ($child->cantine_subscribed ? 'bg-red-200 text-red-800' : 'bg-gray-200 text-gray-600') }}">
                                <span>{{ strtoupper(substr($child->first_name, 0, 1)) }}</span>
                            </div>
                            <div class="min-w-0">
                                <div class="font-medium text-sm text-gray-900 truncate">
                                    {{ $child->full_name }}
                                    @if($notEnrolled)
                                    <span class="inline-block ml-1 px-1.5 py-0.5 bg-gray-200 text-gray-600 rounded text-[10px] font-medium align-middle">Non inscrit</span>
                                    @endif
                                </div>
                                @if($child->allergies || $child->dietary_restrictions)
                                    <button type="button" @click="showDetails = !showDetails"
                                            class="text-xs text-red-600 font-medium flex items-center gap-1 mt-0.5 touch-manipulation">
                                        <i class="fas fa-exclamation-triangle"></i>
                                        <span>{{ $child->allergies ? 'Allergies' : 'Contraintes' }}</span>
                                        <i class="fas fa-chevron-down text-[10px] transition-transform" :class="{ 'rotate-180': showDetails }"></i>
                                    </button>
                                @endif
                            </div>
                        </div>
                        @can('record_cantine_presence')
                        @if($presence)
                            @if($isPresent)
                                <button onclick="toggleCantinePresence({{ $presence->id }}, false)"
                                        class="flex-shrink-0 ml-2 px-3 py-2 bg-green-600 text-white rounded-lg text-xs font-medium hover:bg-green-700 transition-colors">
                                    <i class="fas fa-check mr-1"></i>Présent
                                </button>
                            @else
                                <button onclick="toggleCantinePresence({{ $presence->id }}, true)"
                                        class="flex-shrink-0 ml-2 px-3 py-2 bg-red-500 text-white rounded-lg text-xs font-medium hover:bg-red-600 transition-colors">
                                    <i class="fas fa-times mr-1"></i>Absent
                                </button>
                            @endif
                        @else
                            {{-- Aucune présence générée : création directe via record --}}
                            @if($notEnrolled)
                            <button onclick="createCantinePresence({{ $child->id }}, true)"
                                    class="flex-shrink-0 ml-2 px-3 py-2 bg-white border-2 border-gray-300 text-gray-600 rounded-lg text-xs font-medium hover:border-green-400 hover:bg-green-50 transition-colors">
                                <i class="fas fa-plus mr-1"></i>Présent
                            </button>
                            @else
                            <button onclick="createCantinePresence({{ $child->id }}, true)"
                                    class="flex-shrink-0 ml-2 px-3 py-2 bg-red-500 text-white rounded-lg text-xs font-medium hover:bg-red-600 transition-colors">
                                <i class="fas fa-times mr-1"></i>Absent
                            </button>
                            @endif
                        @endif
                        @endcan
                    </div>
                    @if($child->allergies || $child->dietary_restrictions)
                    <div x-show="showDetails" x-transition.duration.200ms
                         class="px-3 pb-3 space-y-2">
                        @if($child->allergies)
                        <div class="bg-red-100 text-red-800 rounded-lg p-2 text-xs">
                            <div class="font-semibold mb-1"><i class="fas fa-allergies mr-1"></i>Allergies</div>
                            <p>{{ $child->allergies }}</p>
                        </div>
                        @endif
                        @if($child->dietary_restrictions)
                        <div class="bg-orange-100 text-orange-800 rounded-lg p-2 text-xs">
                            <div class="font-semibold mb-1"><i class="fas fa-ban mr-1"></i>Restrictions alimentaires</div>
                            <p>{{ $child->dietary_restrictions }}</p>
                        </div>
                        @endif
                    </div>
                    @endif
                </div>
                @endforeach
            </div>
        </div>
        @endforeach

        @if($groupedChildren->isEmpty())
        <div class="bg-white shadow-lg rounded-xl p-12 text-center text-gray-500">
            <i class="fas fa-utensils text-4xl text-gray-300 mb-2"></i>
            <p>Aucun enfant inscrit à la cantine</p>
            <p class="text-sm mt-1">Cochez "Inscrit à la Cantine" dans la fiche des enfants</p>
        </div>
        @endif
    </div>
</div>

@push('scripts')
<script>
document.getElementById('date-selector').addEventListener('change', updateUrl);
document.getElementById('meal-type-selector').addEventListener('change', updateUrl);

function updateUrl() {
    const date = document.getElementById('date-selector').value;
    const mealType = document.getElementById('meal-type-selector').value;
    window.location.href = `?date=${date}&meal_type=${mealType}`;
}

/**
 * Filtre live des enfants par nom ou classe — tous les enfants sont
 * déjà dans la page : le filtrage est instantané, sans requête serveur.
 * Tolérant à la casse, aux accents et à l'ordre (tous les mots doivent
 * correspondre). Masque les classes vides.
 */
function filterCantineChildren(rawQuery) {
    const query = normalizeSearchText(rawQuery);

    const rows = document.querySelectorAll('[data-child-row]');
    const countBadge = document.getElementById('child-search-count');
    const clearButton = document.getElementById('child-search-clear');

    if (query === '') {
        rows.forEach(row => row.style.display = '');
        document.querySelectorAll('[data-class-card]').forEach(card => card.style.display = '');
        countBadge.classList.add('hidden');
        clearButton.style.display = 'none';
        return;
    }

    const tokens = query.split(/\s+/).filter(Boolean);
    let visible = 0;

    rows.forEach(row => {
        const haystack = row.dataset.search || '';
        const matches = tokens.every(token => haystack.includes(token));
        row.style.display = matches ? '' : 'none';
        if (matches) visible++;
    });

    // Masque les classes sans résultat visible
    document.querySelectorAll('[data-class-card]').forEach(card => {
        const hasVisible = card.querySelector('[data-child-row]:not([style*="display: none"])');
        card.style.display = hasVisible ? '' : 'none';
    });

    countBadge.textContent = visible + (visible > 1 ? ' enfants' : ' enfant');
    countBadge.classList.remove('hidden');
    clearButton.style.display = visible === 0 && query === '' ? 'none' : '';
    if (visible === 0) {
        countBadge.textContent = 'aucun résultat';
        countBadge.classList.add('text-red-500');
    } else {
        countBadge.classList.remove('text-red-500');
    }
}

function clearChildSearch() {
    const input = document.getElementById('child-search');
    input.value = '';
    filterCantineChildren('');
    input.focus();
}

function normalizeSearchText(value) {
    return value.toLowerCase()
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .trim();
}

async function toggleCantinePresence(presenceId, makePresent) {
    try {
        await window.axios.patch(`{{ route('cantine.presences.update', ['__PRESENCE_ID__'], false) }}`.replace('__PRESENCE_ID__', presenceId), {
            is_present: makePresent
        });
        window.location.reload();
    } catch (error) {
        window.alertAxiosError(error, 'la modification');
    }
}

async function createCantinePresence(childId, isPresent) {
    try {
        await window.axios.post(`{{ route('cantine.record', ['__CHILD_ID__'], false) }}`.replace('__CHILD_ID__', childId), {
            date: document.getElementById('date-selector').value,
            meal_type: document.getElementById('meal-type-selector').value,
            is_present: isPresent
        });
        window.location.reload();
    } catch (error) {
        window.alertAxiosError(error, 'l\'enregistrement');
    }
}
</script>
@endpush
@endsection
