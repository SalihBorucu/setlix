<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Song extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'band_id',
        'name',
        'duration_seconds',
        'notes',
        'url',
        'artist',
        'bpm',
    ];

    protected $appends = [
        'formatted_duration',
    ];

    /**
     * Get formatted duration (MM:SS)
     */
    public function getFormattedDurationAttribute(): string
    {
        $minutes = floor($this->duration_seconds / 60);
        $seconds = $this->duration_seconds % 60;
        return sprintf('%02d:%02d', $minutes, $seconds);
    }

    /**
     * Get the band that owns the song
     */
    public function band(): BelongsTo
    {
        return $this->belongsTo(Band::class);
    }

    /**
     * Get the setlists that contain this song.
     */
    public function setlists(): BelongsToMany
    {
        return $this->belongsToMany(Setlist::class, 'setlist_items')
            ->withPivot('order', 'notes')
            ->orderBy('setlist_items.order');
    }

    /**
     * Get the files for the song.
     */
    public function files(): HasMany
    {
        return $this->hasMany(SongFile::class);
    }
}
