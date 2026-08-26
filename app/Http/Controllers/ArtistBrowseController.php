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

        // Persist the chosen filter mode across requests (Like/Discard reloads).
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
            // Artists who liked me, but I haven't liked back yet (excludedIds already
            // removes anyone I already liked, so any mutual match is naturally excluded here).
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

        // The "cancelled swap" date suggestion only applies to the default "See everyone" mode.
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

        if ($artist) {
            $theirFeatureIds = $artist->studio->features->pluck('id')->toArray();
            $myPreferenceIds = $myArtist->featurePreferences->pluck('id')->toArray();

            $missingFeatures = $myArtist->featurePreferences->whereNotIn('id', $theirFeatureIds);
            $additionalFeatures = $artist->studio->features->whereNotIn('id', $myPreferenceIds);

            // Did this artist send me a message when they liked me?
            $theirIntroMessage = Like::where('liker_artist_id', $artist->id)
                ->where('liked_artist_id', $myArtist->id)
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
            'theirIntroMessage'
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

        // If a message was written, make sure the (pending) conversation exists
        // and store this as its first message, so the chat is ready once matched.
        if (!empty($validated['intro_message'])) {
            $conversation = Conversation::betweenArtists($myArtist->id, $validated['liked_artist_id'])
                ?? Conversation::create([
                    'artist_a_id' => $myArtist->id,
                    'artist_b_id' => $validated['liked_artist_id'],
                    'status' => 'pending',
                ]);

            if ($conversation->messages()->doesntExist()) {
                $conversation->messages()->create([
                    'sender_artist_id' => $myArtist->id,
                    'body' => $validated['intro_message'],
                ]);
            }
        }

        session()->forget('availability_search_dates');

        return redirect()->route('explore')->with('status', 'Added to your favorites!');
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

        // Map like_id => has new availability, so the view can flag each card.
        $newAvailabilityByLikeId = $likes->mapWithKeys(
            fn (Like $like) => [$like->id => $like->hasNewAvailability()]
        );

        $matchedArtistIds = Like::where('liker_artist_id', $myArtist->id)
            ->whereIn('liked_artist_id', Like::where('liked_artist_id', $myArtist->id)->pluck('liker_artist_id'))
            ->pluck('liked_artist_id');

        $myPreferenceIds = $myArtist->featurePreferences->pluck('id')->toArray();

        return view('artist-browse.favorites', compact('likes', 'matchedArtistIds', 'myPreferenceIds', 'myArtist', 'newAvailabilityByLikeId'));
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