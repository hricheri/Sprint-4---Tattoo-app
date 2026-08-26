<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Conversation extends Model
{
    protected $fillable = [
        'artist_a_id',
        'artist_b_id',
        'status',
    ];

    public function artistA(): BelongsTo
    {
        return $this->belongsTo(Artist::class, 'artist_a_id');
    }

    public function artistB(): BelongsTo
    {
        return $this->belongsTo(Artist::class, 'artist_b_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public static function betweenArtists(int $artistIdA, int $artistIdB): ?self
    {
        return static::where(function ($q) use ($artistIdA, $artistIdB) {
                $q->where('artist_a_id', $artistIdA)->where('artist_b_id', $artistIdB);
            })
            ->orWhere(function ($q) use ($artistIdA, $artistIdB) {
                $q->where('artist_a_id', $artistIdB)->where('artist_b_id', $artistIdA);
            })
            ->first();
    }

    public function otherArtistId(int $myArtistId): int
    {
        return $this->artist_a_id === $myArtistId ? $this->artist_b_id : $this->artist_a_id;
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    /**
     * Only the artist who liked first can send messages while the
     * conversation is still "pending" (no mutual match yet).
     */
    public function canSend(int $artistId): bool
    {
        if ($this->isOpen()) {
            return true;
        }

        // In "pending" status, only the original sender of the intro message can write.
        $firstMessageSenderId = $this->messages()->oldest()->value('sender_artist_id');

        return $firstMessageSenderId === null || $firstMessageSenderId === $artistId;
    }

    public function unreadCountFor(int $artistId): int
    {
        return $this->messages()
            ->where('sender_artist_id', '!=', $artistId)
            ->whereNull('read_at')
            ->count();
    }
}