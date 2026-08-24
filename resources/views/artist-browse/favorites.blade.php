<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h1 class="font-sans font-black text-3xl text-gray-900">Favorites</h1>
            <a href="{{ route('explore') }}"
                class="font-sans font-extrabold text-sm bg-lima-300 hover:bg-lima-400 text-gray-900 rounded-full px-5 py-2 transition">
                ← Explore
            </a>
        </div>
        <p class="font-sans text-gray-500 mt-1">Artists you're interested in swapping with.</p>
    </x-slot>

    <div class="max-w-3xl mx-auto py-10 px-4 sm:px-6 lg:px-8">

        @if ($likes->isEmpty())
            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-10 text-center">
                <p class="font-sans font-semibold text-gray-500">You haven't liked anyone yet.</p>
                <p class="font-sans text-sm text-gray-400 mt-1">Head to Explore to find artists to swap with.</p>
            </div>
        @else
            <div class="grid sm:grid-cols-2 gap-6">
                @foreach ($likes as $like)
                    @php
                        $artist = $like->liked;
                        $theirFeatureIds = $artist->studio->features->pluck('id')->toArray();
                        $missingIds = array_diff($myPreferenceIds, $theirFeatureIds);
                        $extraFeatures = $artist->studio->features->whereNotIn('id', $myPreferenceIds);

                        $isMatched = $matchedArtistIds->contains($artist->id);
                        $hasNewAvailability = $newAvailabilityByLikeId[$like->id] ?? false;
                        $activeSwap = $isMatched
                            ? \App\Models\Swap::where('status', '!=', 'rechazado')
                                ->where(function ($q) use ($artist, $myArtist) {
                                    $q->where(function ($q2) use ($artist, $myArtist) {
                                        $q2->where('artist_a_id', $myArtist->id)->where('artist_b_id', $artist->id);
                                    })->orWhere(function ($q2) use ($artist, $myArtist) {
                                        $q2->where('artist_a_id', $artist->id)->where('artist_b_id', $myArtist->id);
                                    });
                                })
                                ->latest()
                                ->first()
                            : null;
                    @endphp
                    <div class="bg-white rounded-3xl shadow-sm border {{ $hasNewAvailability ? 'border-lavender-400 ring-2 ring-lavender-200' : ($isMatched ? 'border-lavender-300' : 'border-gray-100') }} overflow-hidden">

                        <div class="relative h-36 bg-gray-100">
                            @if ($artist->studio->photo)
                                <img src="{{ photo_url($artist->studio->photo) }}" alt="Studio" class="w-full h-full object-cover">
                            @endif

                            @if ($activeSwap && $activeSwap->status === 'aceptado')
                                <span class="absolute top-3 right-3 font-sans font-extrabold text-xs uppercase tracking-wide bg-lima-300 text-gray-900 rounded-full px-3 py-1">
                                    ✓ Swap confirmed
                                </span>
                            @elseif ($activeSwap)
                                <span class="absolute top-3 right-3 font-sans font-extrabold text-xs uppercase tracking-wide bg-lavender-300 text-gray-900 rounded-full px-3 py-1">
                                    🤝 Swap in progress
                                </span>
                            @elseif ($isMatched)
                                <span class="absolute top-3 right-3 font-sans font-extrabold text-xs uppercase tracking-wide bg-lavender-300 text-gray-900 rounded-full px-3 py-1">
                                    🎨 Match!
                                </span>
                            @else
                                <span class="absolute top-3 right-3 font-sans font-semibold text-xs uppercase tracking-wide bg-gray-100 text-gray-500 rounded-full px-3 py-1">
                                    💖 Liked
                                </span>
                            @endif
                        </div>

                        <div class="p-5 {{ !$isMatched ? 'opacity-80' : '' }}">
                            <div class="flex items-center justify-between gap-2">
                                <div class="flex items-center gap-2">
                                    @if ($artist->profile_photo)
                                        <img src="{{ photo_url($artist->profile_photo) }}" alt="{{ $artist->user->name }}" class="w-10 h-10 rounded-full object-cover">
                                    @endif
                                    <div>
                                        <h2 class="font-sans font-black text-lg text-gray-900 leading-tight">{{ $artist->user->name }}</h2>
                                        <p class="font-sans text-xs text-lavender-600 font-semibold">{{ $artist->studio->city }}</p>
                                    </div>
                                </div>
                                <a href="{{ route('artists.availability', $artist) }}"
                                    title="View their availability"
                                    class="relative p-2 rounded-full text-gray-400 hover:text-lavender-600 hover:bg-lavender-50 transition shrink-0">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5" />
                                    </svg>
                                    @if ($hasNewAvailability)
                                        <span class="absolute top-0.5 right-0.5 bg-lavender-500 text-white text-[10px] font-sans font-bold rounded-full w-4 h-4 flex items-center justify-center">
                                            1
                                        </span>
                                    @endif
                                </a>
                            </div>

                            @if (empty($missingIds))
                                <div class="mt-3">
                                    <span class="font-sans font-bold text-xs bg-lima-300 text-gray-900 rounded-full px-3 py-1">
                                        ✓ 100% match
                                    </span>
                                </div>
                            @else
                                <div class="mt-3">
                                    <p class="font-sans font-bold text-xs uppercase tracking-wide text-red-500 mb-1.5">Missing</p>
                                    <div class="flex flex-wrap gap-1.5">
                                        @foreach (\App\Models\Feature::whereIn('id', $missingIds)->get() as $feature)
                                            <span class="font-sans text-xs bg-red-50 text-red-600 rounded-full px-2.5 py-1">{{ $feature->name }}</span>
                                        @endforeach
                                    </div>
                                </div>
                            @endif

                            @if ($extraFeatures->isNotEmpty())
                                <div class="mt-3">
                                    <p class="font-sans font-bold text-xs uppercase tracking-wide text-lima-600 mb-1.5">Extras</p>
                                    <div class="flex flex-wrap gap-1.5">
                                        @foreach ($extraFeatures as $feature)
                                            <span class="font-sans text-xs bg-lima-100 text-lima-700 rounded-full px-2.5 py-1">{{ $feature->name }}</span>
                                        @endforeach
                                    </div>
                                </div>
                            @endif

                            @if ($activeSwap)
                                <a href="{{ route('swaps.index') }}" class="mt-4 block text-center font-sans font-bold text-xs bg-lavender-50 text-lavender-700 hover:bg-lavender-100 rounded-full px-3 py-2 transition">
                                    View in My Swaps →
                                </a>
                            @elseif (!$isMatched)
                                <p class="font-sans text-xs text-gray-400 mt-3">
                                    Waiting for them to like you back.
                                </p>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</x-app-layout>