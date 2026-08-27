<?php

namespace App\Http\Controllers;

use App\Models\Artist;
use App\Models\Availability;
use App\Models\Conversation;
use App\Models\Like;
use App\Models\Studio;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ArtistBrowseController extends Controller
{
    public function explore(Request $request)
    {
        $myArtist = Auth::user()->artist;

        if (!$myArtist) {
            return redirect()->route('artist-profile.create');
        }

        if ($request->has('filter')) {
            session(['explore_filter_mode' => $request->query('filter')]);
        }

        if ($request->has('city')) {
            session(['explore_filter_city' => $request->query('city')]);
        }

        $filterMode = session('explore_filter_mode', 'all');
        $filterCity = session('explore_filter_city');

        $likedIds = Like::where('liker_artist_id', $myArtist->id)->pluck('liked_artist_id')->toArray();
        $dismissedIds = session('dismissed_artist_ids', []);
        $excludedIds = array_merge($likedIds, $dismissedIds, [$myArtist->id]);

        $candidatesQuery = Artist::with(['user', 'studio.features', 'home'])
            ->whereNotIn('id', $excludedIds)
            ->whereHas('studio')
            ->whereHas('home');

        if ($filterMode === 'city' && $filterCity) {
            $candidatesQuery->whereHas('studio', fn ($q) => $q->where('city', $filterCity));
        }

        if ($filterMode === 'likes') {
            $likedMeIds = Like::where('liked_artist_id', $myArtist->id)->pluck('liker_artist_id');
            $candidatesQuery->whereIn('id', $likedMeIds);
        }

        $candidates = $candidatesQuery->get();

        $myAvailableDates = [];
        $availabilityFilterEmpty = false;

        if ($filterMode === 'availability') {
            $myAvailableDates = Availability::where('artist_id', $myArtist->id)
                ->pluck('date')
                ->map(fn ($d) => $d->format('Y-m-d'))
                ->toArray();

            if (empty($myAvailableDates)) {
                $availabilityFilterEmpty = true;
                $candidates = $candidates->take(0);
            } else {
                $candidates = $candidates->filter(function (Artist $candidate) use ($myAvailableDates) {
                    $theirDates = Availability::where('artist_id', $candidate->id)
                        ->pluck('date')
                        ->map(fn ($d) => $d->format('Y-m-d'))
                        ->toArray();

                    return count(array_intersect($myAvailableDates, $theirDates)) >= 2;
                })->values();
            }
        }

        $artist = null;
        $matchedByCancelledDates = false;
        $suggestedOverlapRanges = [];

        $searchDates = $filterMode === 'all' ? session('availability_search_dates') : null;

        if ($searchDates && $candidates->isNotEmpty()) {
            $wantedDates = $this->datesInRange($searchDates['start'], $searchDates['end']);

            $prioritized = $candidates->first(function (Artist $candidate) use ($wantedDates, &$suggestedOverlapRanges) {
                $theirDates = Availability::where('artist_id', $candidate->id)
                    ->pluck('date')
                    ->map(fn ($d) => $d->format('Y-m-d'))
                    ->toArray();

                $overlap = array_values(array_intersect($wantedDates, $theirDates));
                sort($overlap);

                if (count($overlap) > 0) {
                    $suggestedOverlapRanges = $this->groupConsecutiveDates($overlap);
                    return true;
                }

                return false;
            });

            if ($prioritized) {
                $artist = $prioritized;
                $matchedByCancelledDates = true;
            }
        }

        if (! $artist) {
            $artist = $candidates->first();
        }

        $missingFeatures = collect();
        $additionalFeatures = collect();
        $theirIntroMessage = null;
        $myIntroMessage = null;

        if ($artist) {
            $theirFeatureIds = $artist->studio->features->pluck('id')->toArray();
            $myPreferenceIds = $myArtist->featurePreferences->pluck('id')->toArray();

            $missingFeatures = $myArtist->featurePreferences->whereNotIn('id', $theirFeatureIds);
            $additionalFeatures = $artist->studio->features->whereNotIn('id', $myPreferenceIds);

            $theirIntroMessage = Like::where('liker_artist_id', $artist->id)
                ->where('liked_artist_id', $myArtist->id)
                ->value('intro_message');

            $myIntroMessage = Like::where('liker_artist_id', $myArtist->id)
                ->where('liked_artist_id', $artist->id)
                ->value('intro_message');
        }

        $availableCities = Studio::whereNotNull('city')
            ->distinct()
            ->orderBy('city')
            ->pluck('city');

        return view('artist-browse.explore', compact(
            'artist',
            'missingFeatures',
            'additionalFeatures',
            'matchedByCancelledDates',
            'suggestedOverlapRanges',
            'filterMode',
            'filterCity',
            'availableCities',
            'availabilityFilterEmpty',
            'theirIntroMessage',
            'myIntroMessage'
        ));
    }

    public function dismiss(Request $request)
    {
        $validated = $request->validate([
            'artist_id' => 'required|exists:artists,id',
        ]);

        $dismissed = session('dismissed_artist_ids', []);
        $dismissed[] = (int) $validated['artist_id'];
        session(['dismissed_artist_ids' => $dismissed]);

        return redirect()->route('explore');
    }

    public function like(Request $request)
    {
        $validated = $request->validate([
            'liked_artist_id' => 'required|exists:artists,id',
            'intro_message' => 'nullable|string|max:140',
        ]);

        $myArtist = Auth::user()->artist;

        $like = Like::firstOrCreate(
            [
                'liker_artist_id' => $myArtist->id,
                'liked_artist_id' => $validated['liked_artist_id'],
            ],
            [
                'intro_message' => $validated['intro_message'] ?? null,
            ]
        );

        if (!empty($validated['intro_message'])) {
            $conversation = $this->recordIntroMessage($myArtist->id, $validated['liked_artist_id'], $validated['intro_message']);
            $this->openConversationIfMatched($conversation, $myArtist->id, $validated['liked_artist_id']);
        }

        session()->forget('availability_search_dates');

        return redirect()->route('explore')->with('status', 'Added to your favorites!');
    }

    public function sendIntroMessage(Request $request, Like $like)
    {
        $myArtist = Auth::user()->artist;

        abort_unless($like->liker_artist_id === $myArtist->id, 403);
        abort_if($like->intro_message !== null, 403, 'You already sent a message.');

        $validated = $request->validate([
            'intro_message' => 'required|string|max:140',
        ]);

        $like->update(['intro_message' => $validated['intro_message']]);

        $conversation = $this->recordIntroMessage($myArtist->id, $like->liked_artist_id, $validated['intro_message']);
        $this->openConversationIfMatched($conversation, $myArtist->id, $like->liked_artist_id);

        return redirect()->route('favorites', ['open_chat' => $like->liked_artist_id]);
    }

    /**
     * Send a free-form chat message via AJAX. Only allowed once the
     * conversation is "open" (both artists liked each other). Returns JSON
     * so the frontend can append it without reloading the page.
     */
    public function sendMessage(Request $request, Conversation $conversation)
    {
        $myArtist = Auth::user()->artist;

        abort_unless(
            $conversation->artist_a_id === $myArtist->id || $conversation->artist_b_id === $myArtist->id,
            403
        );
        abort_unless($conversation->canSend($myArtist->id), 403, 'You can chat freely once you match.');

        $validated = $request->validate([
            'body' => 'required|string|max:1000',
        ]);

        $message = $conversation->messages()->create([
            'sender_artist_id' => $myArtist->id,
            'body' => $validated['body'],
        ]);

        return response()->json([
            'id' => $message->id,
            'body' => $message->body,
            'sender_artist_id' => $message->sender_artist_id,
        ]);
    }

    /**
     * Mark all messages from the other artist as read, called when the chat
     * is opened (flipped) in Favorites.
     */
    public function markConversationRead(Conversation $conversation)
    {
        $myArtist = Auth::user()->artist;

        abort_unless(
            $conversation->artist_a_id === $myArtist->id || $conversation->artist_b_id === $myArtist->id,
            403
        );

        $conversation->messages()
            ->where('sender_artist_id', '!=', $myArtist->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->noContent();
    }

    private function recordIntroMessage(int $myArtistId, int $otherArtistId, string $message): Conversation
    {
        $conversation = Conversation::betweenArtists($myArtistId, $otherArtistId)
            ?? Conversation::create([
                'artist_a_id' => $myArtistId,
                'artist_b_id' => $otherArtistId,
                'status' => 'pending',
            ]);

        if ($conversation->messages()->doesntExist()) {
            $conversation->messages()->create([
                'sender_artist_id' => $myArtistId,
                'body' => $message,
            ]);
        }

        return $conversation;
    }

    private function openConversationIfMatched(Conversation $conversation, int $artistIdA, int $artistIdB): void
    {
        $isMutual = Like::where('liker_artist_id', $artistIdA)->where('liked_artist_id', $artistIdB)->exists()
            && Like::where('liker_artist_id', $artistIdB)->where('liked_artist_id', $artistIdA)->exists();

        if ($isMutual && $conversation->status !== 'open') {
            $conversation->update(['status' => 'open']);
        }
    }

    public function favorites()
    {
        $myArtist = Auth::user()->artist;

        if (!$myArtist) {
            return redirect()->route('artist-profile.create');
        }

        $likes = Like::where('liker_artist_id', $myArtist->id)
            ->with('liked.user', 'liked.studio.features', 'liked.home')
            ->get();

        $newAvailabilityByLikeId = $likes->mapWithKeys(
            fn (Like $like) => [$like->id => $like->hasNewAvailability()]
        );

        $matchedArtistIds = Like::where('liker_artist_id', $myArtist->id)
            ->whereIn('liked_artist_id', Like::where('liked_artist_id', $myArtist->id)->pluck('liker_artist_id'))
            ->pluck('liked_artist_id');

        $conversationsByArtistId = [];
        $unreadByArtistId = [];

        foreach ($matchedArtistIds as $otherArtistId) {
            $conversation = Conversation::betweenArtists($myArtist->id, $otherArtistId);

            if (! $conversation) {
                $conversation = Conversation::create([
                    'artist_a_id' => $myArtist->id,
                    'artist_b_id' => $otherArtistId,
                    'status' => 'open',
                ]);
            } elseif ($conversation->status !== 'open') {
                $conversation->update(['status' => 'open']);
            }

            $conversation->load('messages.sender');
            $conversationsByArtistId[$otherArtistId] = $conversation;
            $unreadByArtistId[$otherArtistId] = $conversation->unreadCountFor($myArtist->id);
        }

        // For non-matched likes, "unread" simply means: they sent me an intro message.
        foreach ($likes as $like) {
            if (! $matchedArtistIds->contains($like->liked_artist_id)) {
                $theirsFav = Like::where('liker_artist_id', $like->liked_artist_id)
                    ->where('liked_artist_id', $myArtist->id)
                    ->value('intro_message');

                if ($theirsFav) {
                    $unreadByArtistId[$like->liked_artist_id] = 1;
                }
            }
        }

        $myPreferenceIds = $myArtist->featurePreferences->pluck('id')->toArray();

        $hasAnyUnread = collect($unreadByArtistId)->sum() > 0;

        return view('artist-browse.favorites', compact(
            'likes',
            'matchedArtistIds',
            'myPreferenceIds',
            'myArtist',
            'newAvailabilityByLikeId',
            'conversationsByArtistId',
            'unreadByArtistId',
            'hasAnyUnread'
        ));
    }

    private function datesInRange(string $start, string $end): array
    {
        $dates = [];
        $current = \Carbon\Carbon::parse($start);
        $endDate = \Carbon\Carbon::parse($end);

        while ($current->lte($endDate)) {
            $dates[] = $current->format('Y-m-d');
            $current->addDay();
        }

        return $dates;
    }

    private function groupConsecutiveDates(array $sortedDates): array
    {
        $ranges = [];
        $rangeStart = $sortedDates[0];
        $rangeEnd = $sortedDates[0];

        for ($i = 1; $i < count($sortedDates); $i++) {
            $prev = \Carbon\Carbon::parse($sortedDates[$i - 1]);
            $current = \Carbon\Carbon::parse($sortedDates[$i]);

            if ($prev->diffInDays($current) === 1) {
                $rangeEnd = $sortedDates[$i];
            } else {
                $ranges[] = ['start' => $rangeStart, 'end' => $rangeEnd];
                $rangeStart = $sortedDates[$i];
                $rangeEnd = $sortedDates[$i];
            }
        }

        $ranges[] = ['start' => $rangeStart, 'end' => $rangeEnd];

        return $ranges;
    }
}