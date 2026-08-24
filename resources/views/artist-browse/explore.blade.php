@php use Illuminate\Support\Facades\Storage; @endphp
<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h1 class="font-sans font-black text-3xl text-gray-900">Explore</h1>

        <p class="font-sans text-gray-500 mt-1">Discover artists to swap studio and home with.</p>
    </x-slot>

    <div class="max-w-md mx-auto py-10 px-4">

        @if (session('status'))
            <div class="bg-lima-100 text-lima-800 font-sans font-semibold rounded-2xl px-6 py-4 mb-6">
                {{ session('status') }}
            </div>
        @endif

        {{-- === FILTER SELECTOR === --}}
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-4 mb-6">
            <div class="grid grid-cols-2 gap-2">
                <a href="{{ route('explore', ['filter' => 'all']) }}"
                    class="text-center font-sans font-bold text-xs rounded-xl px-3 py-2.5 transition
                        {{ $filterMode === 'all' ? 'bg-lima-300 text-gray-900' : 'bg-gray-100 text-gray-600 hover:bg-gray-200' }}">
                    See everyone
                </a>
                <a href="{{ route('explore', ['filter' => 'availability']) }}"
                    class="text-center font-sans font-bold text-xs rounded-xl px-3 py-2.5 transition
                        {{ $filterMode === 'availability' ? 'bg-lima-300 text-gray-900' : 'bg-gray-100 text-gray-600 hover:bg-gray-200' }}">
                    My availability
                </a>
                <a href="{{ route('explore', ['filter' => 'likes']) }}"
                    class="text-center font-sans font-bold text-xs rounded-xl px-3 py-2.5 transition
                        {{ $filterMode === 'likes' ? 'bg-lima-300 text-gray-900' : 'bg-gray-100 text-gray-600 hover:bg-gray-200' }}">
                    Liked me
                </a>
                <div x-data="{ open: false }" class="relative">
                    <button type="button" @click="open = !open"
                        class="w-full text-center font-sans font-bold text-xs rounded-xl px-3 py-2.5 transition
                            {{ $filterMode === 'city' ? 'bg-lima-300 text-gray-900' : 'bg-gray-100 text-gray-600 hover:bg-gray-200' }}">
                        {{ $filterMode === 'city' && $filterCity ? $filterCity : 'By city' }}
                    </button>
                    <div x-show="open" @click.outside="open = false" x-cloak
                        class="absolute right-0 mt-2 w-40 bg-white rounded-xl shadow-lg border border-gray-100 z-20 max-h-56 overflow-y-auto">
                        @forelse ($availableCities as $city)
                            <a href="{{ route('explore', ['filter' => 'city', 'city' => $city]) }}"
                                class="block font-sans text-sm text-gray-700 hover:bg-gray-50 px-4 py-2 first:rounded-t-xl last:rounded-b-xl">
                                {{ $city }}
                            </a>
                        @empty
                            <p class="font-sans text-sm text-gray-400 px-4 py-2">No cities yet</p>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>

        @if (!$artist)
            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-10 text-center">
                <p class="font-sans font-semibold text-gray-500">No more artists to explore right now.</p>
                <p class="font-sans text-sm text-gray-400 mt-1">Check back later, or take a look at your favorites.</p>
            </div>
        @else
            @if ($matchedByCancelledDates ?? false)
                <a href="{{ route('artists.availability', $artist) }}" class="block bg-lavender-100 border border-lavender-300 rounded-2xl px-5 py-3 mb-4 hover:bg-lavender-200 transition">
                    <p class="font-sans font-semibold text-sm text-lavender-700 mb-1">
                        ✨ Suggested because their availability matches your open dates.
                    </p>
                    @if (!empty($suggestedOverlapRanges))
                        <p class="font-sans text-xs text-lavender-600">
                            Available:
                            @foreach ($suggestedOverlapRanges as $i => $range)
                                {{ \Carbon\Carbon::parse($range['start'])->format('M j') }}@if($range['start'] !== $range['end']) – {{ \Carbon\Carbon::parse($range['end'])->format('M j') }}@endif{{ $i < count($suggestedOverlapRanges) - 1 ? ', ' : '' }}
                            @endforeach
                            · view full calendar →
                        </p>
                    @endif
                </a>
            @endif

            <div class="bg-white rounded-3xl shadow-lg overflow-hidden border border-gray-100">

                <div class="relative h-44 bg-gray-100">
                    @if ($artist->studio->photo)
                        <img src="{{ photo_url($artist->studio->photo) }}" alt="Studio" class="w-full h-full object-cover">
                    @endif
                    <span class="absolute top-3 left-3 font-sans font-extrabold text-xs uppercase tracking-wide bg-lima-300 text-gray-900 rounded-full px-3 py-1">
                        Studio
                    </span>
                </div>

                <div class="relative h-44 bg-gray-100">
                    @if ($artist->home->photo)
                        <img src="{{ photo_url($artist->home->photo) }}" alt="Home" class="w-full h-full object-cover">
                    @endif
                    <span class="absolute top-3 left-3 font-sans font-extrabold text-xs uppercase tracking-wide bg-lavender-300 text-gray-900 rounded-full px-3 py-1">
                        Home
                    </span>
                </div>

                <div class="p-6">
                    <div class="flex items-center gap-3">
                        @if ($artist->profile_photo)
                            <img src="{{ photo_url($artist->profile_photo) }}" alt="{{ $artist->user->name }}" class="w-12 h-12 rounded-full object-cover">
                        @endif
                        <div>
                            <h2 class="font-sans font-black text-xl text-gray-900 leading-tight">{{ $artist->user->name }}</h2>
                            <p class="font-sans text-sm text-lavender-600 font-semibold">{{ $artist->studio->city }}</p>
                        </div>
                    </div>

                    @if ($artist->bio)
                        <p class="font-sans text-sm text-gray-600 mt-3">{{ $artist->bio }}</p>
                    @endif

                    @if ($missingFeatures->isEmpty())
                        <div class="mt-4">
                            <span class="font-sans font-bold text-sm bg-lima-300 text-gray-900 rounded-full px-4 py-1.5">
                                ✓ 100% match on your must-haves
                            </span>
                        </div>
                    @else
                        <div class="mt-4">
                            <p class="font-sans font-bold text-xs uppercase tracking-wide text-red-500 mb-1.5">Missing</p>
                            <div class="flex flex-wrap gap-1.5">
                                @foreach ($missingFeatures as $feature)
                                    <span class="font-sans text-xs bg-red-50 text-red-600 rounded-full px-3 py-1">{{ $feature->name }}</span>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    @if ($additionalFeatures->isNotEmpty())
                        <div class="mt-3">
                            <p class="font-sans font-bold text-xs uppercase tracking-wide text-lima-600 mb-1.5">Extras</p>
                            <div class="flex flex-wrap gap-1.5">
                                @foreach ($additionalFeatures as $feature)
                                    <span class="font-sans text-xs bg-lima-100 text-lima-700 rounded-full px-3 py-1">{{ $feature->name }}</span>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>
            </div>

            <div class="flex gap-4 mt-6">
                <form method="POST" action="{{ route('explore.dismiss') }}" class="flex-1">
                    @csrf
                    <input type="hidden" name="artist_id" value="{{ $artist->id }}">
                    <button type="submit"
                        class="w-full font-sans font-extrabold text-gray-700 bg-gray-100 hover:bg-gray-200 rounded-2xl py-4 transition">
                        ✕ Discard
                    </button>
                </form>
                <form method="POST" action="{{ route('likes.store') }}" class="flex-1">
                    @csrf
                    <input type="hidden" name="liked_artist_id" value="{{ $artist->id }}">
                    <button type="submit"
                        class="w-full font-sans font-extrabold text-gray-900 bg-lima-300 hover:bg-lima-400 rounded-2xl py-4 transition">
                        💖 Like
                    </button>
                </form>
            </div>
        @endif
    </div>
</x-app-layout>