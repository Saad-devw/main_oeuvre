<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                    {{ __('Historique des documents') }}
                </h2>
                <p class="text-sm text-gray-500 mt-0.5">Documents déjà générés, à télécharger sans les régénérer</p>
            </div>
            <a href="{{ route('documents.index') }}"
                class="inline-flex items-center gap-1.5 px-4 py-2 text-sm font-medium text-white rounded-lg transition-colors"
                style="background: #1a6b3a;">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                </svg>
                Nouvelle génération
            </a>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4">

            {{-- Messages --}}
            @if (session('success'))
                <div class="px-4 py-3 text-sm rounded-lg bg-green-50 text-green-800">{{ session('success') }}</div>
            @endif
            @if ($errors->has('general'))
                <div class="px-4 py-3 text-sm rounded-lg bg-red-50 text-red-700">{{ $errors->first('general') }}</div>
            @endif

            <div class="bg-white border border-gray-100 rounded-xl shadow-sm overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="bg-gray-50 border-b border-gray-100 text-xs uppercase tracking-wider text-gray-400">
                                <th class="px-5 py-3 text-left font-medium">Généré le</th>
                                <th class="px-5 py-3 text-left font-medium">Période</th>
                                <th class="px-5 py-3 text-left font-medium">Jours × Prix</th>
                                <th class="px-5 py-3 text-left font-medium">Net / ouvrier</th>
                                <th class="px-5 py-3 text-left font-medium">Ouvriers</th>
                                <th class="px-5 py-3 text-left font-medium">Fichier</th>
                                <th class="px-5 py-3 text-right font-medium">Actions</th>
                            </tr>
                        </thead>

                        @forelse ($generations as $g)
                            {{-- one tbody per generation so each can expand its worker list --}}
                            <tbody x-data="{ open: false }" class="border-b border-gray-100 last:border-0">
                                <tr class="hover:bg-gray-50/60 transition-colors">

                                    <td class="px-5 py-3.5">
                                        <p class="font-medium text-gray-900">{{ $g->created_at->format('d/m/Y') }}</p>
                                        <p class="text-xs text-gray-400">
                                            {{ $g->created_at->format('H:i') }}
                                            @if ($g->creator) · {{ $g->creator->name }} @endif
                                        </p>
                                    </td>

                                    <td class="px-5 py-3.5 text-gray-600">
                                        {{ $g->start_date->format('d/m/Y') }}
                                        <span class="text-gray-300 mx-1">→</span>
                                        {{ $g->end_date->format('d/m/Y') }}
                                    </td>

                                    <td class="px-5 py-3.5 text-gray-600">
                                        {{ $g->working_days ?? '—' }} j
                                        <span class="text-gray-300 mx-1">×</span>
                                        {{ number_format($g->price_per_day, 2, ',', ' ') }} DH
                                    </td>

                                    <td class="px-5 py-3.5 font-medium text-gray-900">
                                        {{ number_format($g->salaire_net, 2, ',', ' ') }} DH
                                    </td>

                                    <td class="px-5 py-3.5">
                                        <button type="button" @click="open = !open"
                                            class="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-medium rounded-full bg-gray-100 text-gray-600 hover:bg-gray-200 transition-colors">
                                            {{ $g->employee_count }} ouvrier(s)
                                            <svg class="w-3 h-3 transition-transform" :class="open ? 'rotate-180' : ''"
                                                fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7" />
                                            </svg>
                                        </button>
                                    </td>

                                    <td class="px-5 py-3.5">
                                        @if ($g->file_exists)
                                            <span class="inline-block text-xs font-medium px-2 py-0.5 rounded-md
                                                {{ $g->file_ext === 'ZIP' ? 'bg-amber-50 text-amber-700' : 'bg-red-50 text-red-700' }}">
                                                {{ $g->file_ext }}
                                            </span>
                                            <span class="text-xs text-gray-400 ml-1">
                                                {{ \Illuminate\Support\Number::fileSize($g->file_size, 1) }}
                                            </span>
                                        @else
                                            <span class="text-xs text-gray-400">Non conservé</span>
                                        @endif
                                    </td>

                                    <td class="px-5 py-3.5">
                                        <div class="flex items-center justify-end gap-2">

                                            @if ($g->file_exists)
                                                <a href="{{ route('documents.download', $g) }}"
                                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium text-white rounded-lg transition hover:brightness-110"
                                                    style="background:#1a6b3a;">
                                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                            d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                                                    </svg>
                                                    Télécharger
                                                </a>
                                            @else
                                                <form method="POST" action="{{ route('documents.regenerate', $g) }}"
                                                    onsubmit="this.querySelector('button').disabled = true; this.querySelector('span').textContent = 'Génération…';">
                                                    @csrf
                                                    <button type="submit"
                                                        class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium text-gray-700 bg-white border border-gray-200 rounded-lg hover:bg-gray-50 transition-colors disabled:opacity-60">
                                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                                d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                                                        </svg>
                                                        <span>Régénérer</span>
                                                    </button>
                                                </form>
                                            @endif

                                            <form method="POST" action="{{ route('documents.destroy', $g) }}"
                                                onsubmit="return confirm('Supprimer cette génération et son fichier ?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" title="Supprimer"
                                                    class="p-1.5 rounded-lg text-gray-400 hover:bg-red-50 hover:text-red-500 transition-colors">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                            d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                    </svg>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>

                                {{-- expandable list of workers --}}
                                <tr x-show="open" x-transition style="display:none;">
                                    <td colspan="7" class="px-5 pb-4 pt-0 bg-gray-50/60">
                                        <div class="flex flex-wrap gap-1.5 pt-3">
                                            @foreach ($g->ouvriers->sortBy('full_name') as $o)
                                                <span class="text-xs px-2.5 py-1 rounded-full bg-white border border-gray-200 text-gray-600">
                                                    {{ $o->full_name }}
                                                </span>
                                            @endforeach
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        @empty
                            <tbody>
                                <tr>
                                    <td colspan="7" class="px-5 py-16 text-center text-gray-400">
                                        <svg class="w-10 h-10 mx-auto mb-3 opacity-25" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                                                d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                        </svg>
                                        <p class="text-sm">Aucun document généré pour le moment.</p>
                                    </td>
                                </tr>
                            </tbody>
                        @endforelse
                    </table>
                </div>

                @if ($generations->hasPages())
                    <div class="px-5 py-3.5 border-t border-gray-100">
                        {{ $generations->links() }}
                    </div>
                @endif
            </div>

        </div>
    </div>
</x-app-layout>
