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
                @if ($availabilityFilterEmpty ?? false)
                    <p class="font-sans font-semibold text-gray-500">You haven't marked any available dates yet.</p>
                    <p class="font-sans text-sm text-gray-400 mt-1">
                        <a href="{{ route('availability') }}" class="text-lavender-600 hover:underline">Set your availability</a>
                        to see artists that match your dates.
                    </p>
                @elseif ($filterMode === 'likes')
                    <p class="font-sans font-semibold text-gray-500">No one has liked you yet.</p>
                    <p class="font-sans text-sm text-gray-400 mt-1">Check back later, or explore other artists to swap with.</p>
                @elseif ($filterMode === 'city')
                    <p class="font-sans font-semibold text-gray-500">No artists in {{ $filterCity }} right now.</p>
                    <p class="font-sans text-sm text-gray-400 mt-1">Try a different city or check back later.</p>
                @else
                    <p class="font-sans font-semibold text-gray-500">No more artists to explore right now.</p>
                    <p class="font-sans text-sm text-gray-400 mt-1">Check back later, or take a look at your favorites.</p>
                @endif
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

            @if ($filterMode === 'likes')
                <div class="bg-lima-100 border border-lima-300 rounded-2xl px-5 py-3 mb-4">
                    <p class="font-sans font-semibold text-sm text-lima-800">
                        💖 {{ $artist->user->name }} liked you! Like them back to match.
                    </p>
                </div>
            @endif

            <style>
                @keyframes cardBuzz {
                    0%, 100% { transform: scale(1) translateY(0); }
                    20% { transform: scale(1.025) translateY(-2px); }
                    40% { transform: scale(0.99) translateY(1px); }
                    60% { transform: scale(1.01) translateY(-1px); }
                    80% { transform: scale(1) translateY(0.5px); }
                }
                .flip-shell { perspective: 1200px; }
                .flip-inner {
                    position: relative;
                    width: 100%;
                    transform-style: preserve-3d;
                    transition: transform 0.6s cubic-bezier(0.4, 0.2, 0.2, 1);
                }
                .flip-inner.is-flipped { transform: rotateY(180deg); }
                .flip-face {
                    backface-visibility: hidden;
                    -webkit-backface-visibility: hidden;
                }
                .flip-back {
                    position: absolute;
                    inset: 0;
                    transform: rotateY(180deg);
                    display: flex;
                    flex-direction: column;
                }
                .has-message-attention:not(.is-flipped) {
                    animation: cardBuzz 0.6s ease-in-out 1;
                }
            </style>

            <div x-data="{ flipped: false, message: '' }" class="flip-shell">
                <div class="flip-inner" :class="{ 'is-flipped': flipped }" style="min-height: 560px;">

                    {{-- FRONT: normal profile card --}}
                    <div class="flip-face bg-white rounded-3xl shadow-lg overflow-hidden border border-gray-100 {{ $theirIntroMessage ? 'has-message-attention' : '' }}">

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
                            <div class="flex items-center justify-between gap-3">
                                <div class="flex items-center gap-3">
                                    @if ($artist->profile_photo)
                                        <img src="{{ photo_url($artist->profile_photo) }}" alt="{{ $artist->user->name }}" class="w-12 h-12 rounded-full object-cover">
                                    @endif
                                    <div>
                                        <h2 class="font-sans font-black text-xl text-gray-900 leading-tight">{{ $artist->user->name }}</h2>
                                        <p class="font-sans text-sm text-lavender-600 font-semibold">{{ $artist->studio->city }}</p>
                                    </div>
                                </div>
                                <div class="flex items-center gap-1 shrink-0">
                                    <button type="button" @click="flipped = true"
                                        class="font-sans font-bold text-xs rounded-full px-3 py-2 flex items-center gap-1 transition
                                            {{ $theirIntroMessage ? 'bg-lavender-500 text-white hover:bg-lavender-600' : 'bg-gray-100 text-gray-500 hover:bg-gray-200' }}">
                                        💬 {{ $theirIntroMessage ? 'Tap to read' : 'Tap to text' }}
                                    </button>
                                    <a href="{{ route('artists.availability', $artist) }}"
                                        title="View their availability"
                                        class="p-2 rounded-full text-gray-400 hover:text-lavender-600 hover:bg-lavender-50 transition">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5" />
                                        </svg>
                                    </a>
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

                    {{-- BACK: framed chat --}}
                    <div class="flip-face flip-back rounded-3xl shadow-lg overflow-hidden bg-gray-50 border border-gray-100">

                        <div class="flex items-center gap-3 px-5 py-4 bg-white border-b border-gray-100 shrink-0">
                            <button type="button" @click="flipped = false" class="text-gray-400 hover:text-gray-600 font-sans font-bold text-lg leading-none">
                                ←
                            </button>
                            @if ($artist->profile_photo)
                                <img src="{{ photo_url($artist->profile_photo) }}" alt="{{ $artist->user->name }}" class="w-9 h-9 rounded-full object-cover">
                            @endif
                            <div>
                                <p class="font-sans font-bold text-sm text-gray-900 leading-tight">{{ $artist->user->name }}</p>
                                <p class="font-sans text-xs text-gray-400">{{ $artist->studio->city }}</p>
                            </div>
                        </div>

                        <div class="flex-1 px-5 py-5 space-y-3 overflow-y-auto">
                            @if ($theirIntroMessage)
                                <div class="flex justify-start">
                                    <div class="max-w-[80%] bg-lavender-100 rounded-2xl rounded-tl-sm px-4 py-2.5 box-border">
                                        <p class="font-sans text-sm text-lavender-900 leading-relaxed" style="word-break: break-word; overflow-wrap: anywhere;">{{ $theirIntroMessage }}</p>
                                    </div>
                                </div>
                            @endif

                            @if ($myIntroMessage)
                                <div class="flex justify-end">
                                    <div class="max-w-[80%] bg-lima-200 rounded-2xl rounded-tr-sm px-4 py-2.5 box-border">
                                        <p class="font-sans text-sm text-gray-900 leading-relaxed" style="word-break: break-word; overflow-wrap: anywhere;">{{ $myIntroMessage }}</p>
                                    </div>
                                </div>
                            @endif

                            @if (!$theirIntroMessage && !$myIntroMessage)
                                <p class="font-sans text-sm text-gray-400 text-center pt-10">No messages yet.</p>
                            @endif
                        </div>

                        <div class="shrink-0 border-t border-gray-100 bg-white p-4">
                            @if ($myIntroMessage)
                                <p class="font-sans text-xs text-gray-400 text-center">
                                    Your message has been sent. You'll be able to chat freely once you match.
                                </p>
                            @else
                                <div class="flex gap-2">
                                    <input type="text" x-model="message" maxlength="140"
                                        form="like-form-{{ $artist->id }}" name="intro_message"
                                        placeholder="Say hi, ask about their dates, anything!"
                                        class="flex-1 rounded-2xl border-gray-200 font-sans text-sm focus:border-lavender-400 focus:ring-lavender-400">
                                    <button type="submit" form="like-form-{{ $artist->id }}"
                                        class="font-sans font-extrabold text-gray-900 bg-lima-300 hover:bg-lima-400 rounded-full px-4 transition shrink-0">
                                        💖
                                    </button>
                                </div>
                                <p class="font-sans text-xs text-gray-400 mt-1 text-right" x-text="`${message.length}/140`"></p>
                            @endif
                        </div>
                    </div>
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
                <form id="like-form-{{ $artist->id }}" method="POST" action="{{ route('likes.store') }}" class="flex-1">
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