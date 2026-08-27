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
            <style>
                @keyframes cardBuzzFav {
                    0%, 100% { transform: scale(1) translateY(0); }
                    20% { transform: scale(1.02) translateY(-1.5px); }
                    40% { transform: scale(0.995) translateY(1px); }
                    60% { transform: scale(1.008) translateY(-0.5px); }
                    80% { transform: scale(1) translateY(0.3px); }
                }
                .has-unread-attention-fav:not(.is-flipped) {
                    animation: cardBuzzFav 0.6s ease-in-out 1;
                }
                .flip-shell-fav { perspective: 1200px; }
                .flip-inner-fav {
                    position: relative;
                    width: 100%;
                    transform-style: preserve-3d;
                    transition: transform 0.6s cubic-bezier(0.4, 0.2, 0.2, 1);
                }
                .flip-inner-fav.is-flipped { transform: rotateY(180deg); }
                .flip-face-fav {
                    backface-visibility: hidden;
                    -webkit-backface-visibility: hidden;
                }
                .flip-back-fav {
                    position: absolute;
                    inset: 0;
                    transform: rotateY(180deg);
                    display: flex;
                    flex-direction: column;
                }
            </style>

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

                        $theirIntroMessageFav = \App\Models\Like::where('liker_artist_id', $artist->id)
                            ->where('liked_artist_id', $myArtist->id)
                            ->value('intro_message');

                        $conversation = $isMatched ? ($conversationsByArtistId[$artist->id] ?? null) : null;
                        $hasUnread = ($unreadByArtistId[$artist->id] ?? 0) > 0;
                        $shouldOpenNow = request()->query('open_chat') == $artist->id;
                    @endphp
                    <div x-data="{
                            flipped: {{ $shouldOpenNow ? 'true' : 'false' }},
                            message: '',
                            messages: @js($isMatched && $conversation ? $conversation->messages->map(fn($m) => ['id' => $m->id, 'body' => $m->body, 'sender_artist_id' => $m->sender_artist_id])->values() : []),
                            sending: false,
                            async sendChatMessage() {
                                if (!this.message.trim() || this.sending) return;
                                this.sending = true;
                                const body = this.message;
                                this.message = '';
                                try {
                                    const res = await fetch('{{ $isMatched && $conversation ? route('conversations.send-message', $conversation) : '' }}', {
                                        method: 'POST',
                                        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
                                        body: JSON.stringify({ body })
                                    });
                                    if (res.ok) {
                                        const msg = await res.json();
                                        this.messages.push(msg);
                                        this.$nextTick(() => { this.$refs.chatScroll.scrollTop = this.$refs.chatScroll.scrollHeight; });
                                    }
                                } finally {
                                    this.sending = false;
                                }
                            }
                        }"
                        @if ($isMatched && $conversation)
                            x-init="if (flipped) { fetch('{{ route('conversations.mark-read', $conversation) }}', { method: 'POST', headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' } }) }"
                        @endif
                        class="flip-shell-fav">
                        <div class="flip-inner-fav" :class="{ 'is-flipped': flipped }" style="min-height: 460px;">

                            {{-- FRONT --}}
                            <div class="flip-face-fav bg-white rounded-3xl shadow-sm border {{ $hasNewAvailability ? 'border-lavender-400 ring-2 ring-lavender-200' : ($isMatched ? 'border-lavender-300' : 'border-gray-100') }} overflow-hidden {{ $hasUnread ? 'has-unread-attention-fav' : '' }}">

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

                                <div class="p-5 {{ !$isMatched ? 'opacity-90' : '' }}">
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
                                        <div class="flex items-center gap-1 shrink-0">
                                            <button type="button" @click="flipped = true" title="Chat"
                                                class="p-2 rounded-full transition
                                                    {{ $hasUnread ? 'text-lavender-600 border-2 border-lavender-400' : 'text-gray-400 hover:text-lavender-600 hover:bg-lavender-50 border-2 border-transparent' }}">
                                                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M8.625 12a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0H8.25m4.125 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0H12m4.125 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0h-.375M21 12c0 4.556-4.03 8.25-9 8.25a9.764 9.764 0 01-2.555-.337A5.972 5.972 0 015.41 20.97a5.969 5.969 0 01-.474-.065 4.48 4.48 0 00.978-2.025c.09-.457-.133-.901-.467-1.226C3.93 16.178 3 14.189 3 12c0-4.556 4.03-8.25 9-8.25s9 3.694 9 8.25z" />
                                                </svg>
                                            </button>
                                            <a href="{{ route('artists.availability', $artist) }}"
                                                title="View their availability"
                                                class="relative p-2 rounded-full text-gray-400 hover:text-lavender-600 hover:bg-lavender-50 transition">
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

                            {{-- BACK: chat --}}
                            <div class="flip-face-fav flip-back-fav rounded-3xl shadow-sm overflow-hidden bg-gray-50 border border-gray-100">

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

                                <div class="flex-1 px-5 py-5 space-y-3 overflow-y-auto" x-ref="chatScroll">
                                    @if ($isMatched && $conversation)
                                        <template x-if="messages.length === 0">
                                            <p class="font-sans text-sm text-gray-400 text-center pt-10">No messages yet. Say hi!</p>
                                        </template>
                                        <template x-for="msg in messages" :key="msg.id">
                                            <div :class="msg.sender_artist_id === {{ $myArtist->id }} ? 'flex justify-end' : 'flex justify-start'">
                                                <div :class="msg.sender_artist_id === {{ $myArtist->id }} ? 'max-w-[80%] bg-lima-200 rounded-2xl rounded-tr-sm px-4 py-2.5 box-border' : 'max-w-[80%] bg-lavender-100 rounded-2xl rounded-tl-sm px-4 py-2.5 box-border'">
                                                    <p class="font-sans text-sm leading-relaxed" :class="msg.sender_artist_id === {{ $myArtist->id }} ? 'text-gray-900' : 'text-lavender-900'" style="word-break: break-word; overflow-wrap: anywhere;" x-text="msg.body"></p>
                                                </div>
                                            </div>
                                        </template>
                                    @else
                                        @if ($theirIntroMessageFav)
                                            <div class="flex justify-start">
                                                <div class="max-w-[80%] bg-lavender-100 rounded-2xl rounded-tl-sm px-4 py-2.5 box-border">
                                                    <p class="font-sans text-sm text-lavender-900 leading-relaxed" style="word-break: break-word; overflow-wrap: anywhere;">{{ $theirIntroMessageFav }}</p>
                                                </div>
                                            </div>
                                        @endif

                                        @if ($like->intro_message)
                                            <div class="flex justify-end">
                                                <div class="max-w-[80%] bg-lima-200 rounded-2xl rounded-tr-sm px-4 py-2.5 box-border">
                                                    <p class="font-sans text-sm text-gray-900 leading-relaxed" style="word-break: break-word; overflow-wrap: anywhere;">{{ $like->intro_message }}</p>
                                                </div>
                                            </div>
                                        @endif

                                        @if (!$theirIntroMessageFav && !$like->intro_message)
                                            <p class="font-sans text-sm text-gray-400 text-center pt-10">No messages yet.</p>
                                        @endif
                                    @endif
                                </div>

                                <div class="shrink-0 border-t border-gray-100 bg-white p-4">
                                    @if ($isMatched && $conversation)
                                        <div class="flex gap-2">
                                            <input type="text" x-model="message" @keydown.enter="sendChatMessage()" maxlength="1000"
                                                placeholder="Type a message..."
                                                class="flex-1 rounded-2xl border-gray-200 font-sans text-sm focus:border-lavender-400 focus:ring-lavender-400">
                                            <button type="button" @click="sendChatMessage()" :disabled="sending"
                                                class="font-sans font-extrabold text-gray-900 bg-lima-300 hover:bg-lima-400 rounded-full px-4 transition shrink-0 disabled:opacity-50">
                                                ➤
                                            </button>
                                        </div>
                                    @elseif ($like->intro_message)
                                        <p class="font-sans text-xs text-gray-400 text-center">
                                            Your message has been sent. You'll be able to chat freely once you match.
                                        </p>
                                    @else
                                        <form method="POST" action="{{ route('favorites.send-message', $like) }}">
                                            @csrf
                                            <div class="flex gap-2">
                                                <input type="text" x-model="message" name="intro_message" maxlength="140"
                                                    placeholder="Say hi, ask about their dates, anything!"
                                                    class="flex-1 rounded-2xl border-gray-200 font-sans text-sm focus:border-lavender-400 focus:ring-lavender-400">
                                                <button type="submit"
                                                    class="font-sans font-extrabold text-gray-900 bg-lima-300 hover:bg-lima-400 rounded-full px-4 transition shrink-0">
                                                    💖
                                                </button>
                                            </div>
                                            <p class="font-sans text-xs text-gray-400 mt-1 text-right" x-text="`${message.length}/140`"></p>
                                        </form>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</x-app-layout>