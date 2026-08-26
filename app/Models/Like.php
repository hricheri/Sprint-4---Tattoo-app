<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

class Like extends Model
{
    protected $fillable = [
        'liker_artist_id',
        'liked_artist_id',
        'intro_message',
        'match_seen_at',
        'availability_seen_at',
    ];

    protected $casts = [
        'match_seen_at' => 'datetime',
        'availability_seen_at' => 'datetime',
    ];

    public function liker(): BelongsTo
    {
        return $this->belongsTo(Artist::class, 'liker_artist_id');
    }

    public function liked(): BelongsTo
    {
        return $this->belongsTo(Artist::class, 'liked_artist_id');
    }

    public static function mutualMatchArtistIdsFor(int $artistId): Collection
    {
        return static::where('liker_artist_id', $artistId)
            ->whereIn('liked_artist_id', static::where('liked_artist_id', $artistId)->pluck('liker_artist_id'))
            ->pluck('liked_artist_id');
    }

    /**
     * Matches mutuos con $artistId que todavía no tienen ningún swap
     * pendiente, aceptado, o cancelado con esa persona. Un swap "rechazado"
     * (fechas propuestas que no llegaron a confirmarse) SÍ permite reintentar
     * — pero un swap cancelado (después de haber estado confirmado) es un
     * compromiso real que se rompió, y bloquea el match para siempre.
     */
    public static function pendingMatchArtistIdsFor(int $artistId): Collection
    {
        $matchedIds = static::mutualMatchArtistIdsFor($artistId);

        $blockedArtistIds = Swap::where(function ($q) use ($artistId) {
                $q->where('artist_a_id', $artistId)->orWhere('artist_b_id', $artistId);
            })
            ->whereIn('status', ['pendiente', 'aceptado', 'cancelado'])
            ->get()
            ->flatMap(fn (Swap $s) => [$s->artist_a_id, $s->artist_b_id])
            ->unique();

        return $matchedIds->diff($blockedArtistIds)->values();
    }

    public static function unseenMatchesFor(int $artistId)
    {
        return static::where('liker_artist_id', $artistId)
            ->whereNull('match_seen_at')
            ->whereIn('liked_artist_id', static::pendingMatchArtistIdsFor($artistId));
    }

    /**
     * True if the artist I liked has added new availability days since the
     * last time I checked their calendar (availability_seen_at). Uses the
     * Availability rows' created_at compared against my last-seen timestamp.
     */
    public function hasNewAvailability(): bool
    {
        $newestAvailability = Availability::where('artist_id', $this->liked_artist_id)
            ->orderByDesc('created_at')
            ->value('created_at');

        if (! $newestAvailability) {
            return false;
        }

        if (! $this->availability_seen_at) {
            return true;
        }

        return $newestAvailability->gt($this->availability_seen_at);
    }

    /**
     * How many of my likes (artists I'm interested in) have new availability
     * I haven't checked yet.
     */
    public static function countUnseenAvailabilityFor(int $artistId): int
    {
        return static::where('liker_artist_id', $artistId)
            ->get()
            ->filter(fn (Like $like) => $like->hasNewAvailability())
            ->count();
    }
}