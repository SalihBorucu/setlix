<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Setlist extends Model
{
    use SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<string>
     */
    protected $fillable = [
        'band_id',
        'name',
        'description',
        'total_duration',
        'song_order',
        'is_public',
        'public_slug',
        'target_duration',
        'client_name',
        'client_email',
        'submitted_at'
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'song_order' => 'array',
        'total_duration' => 'integer',
        'is_public' => 'boolean',
        'submitted_at' => 'datetime'
    ];

    /**
     * Get the band that owns the setlist.
     */
    public function band(): BelongsTo
    {
        return $this->belongsTo(Band::class);
    }

    /**
     * Get the songs in this setlist.
     */
    public function songs(): BelongsToMany
    {
        return $this->belongsToMany(Song::class, 'setlist_items')
            ->withPivot('order', 'notes')
            ->orderBy('setlist_items.order');
    }

    /**
     * Recalculate the total duration from the items (songs and breaks).
     */
    public function updateTotalDuration(): void
    {
        $this->update(['total_duration' => $this->items()->sum('duration_seconds')]);
    }

    /**
     * Replace every item, keeping the given order.
     *
     * @param  iterable<array<string, mixed>|SetlistItem>  $items
     */
    public function replaceItems(iterable $items): void
    {
        $now = now();

        $rows = collect($items)->values()->map(fn ($item, int $order) => [
            'setlist_id' => $this->id,
            'type' => $item['type'],
            'song_id' => $item['song_id'] ?? null,
            'title' => $item['title'] ?? null,
            'duration_seconds' => $item['duration_seconds'],
            'notes' => $item['notes'] ?? null,
            'order' => $order,
            'created_at' => $now,
            'updated_at' => $now,
        ])->all();

        DB::transaction(function () use ($rows) {
            SetlistItem::where('setlist_id', $this->id)->delete();
            SetlistItem::insert($rows);
        });
    }

    /**
     * Format the total duration as a human-readable string.
     */
    public function getFormattedDurationAttribute(): string
    {
        $minutes = floor($this->total_duration / 60);
        $seconds = $this->total_duration % 60;

        return sprintf('%d:%02d', $minutes, $seconds);
    }

    public function items(): HasMany
    {
        return $this->hasMany(SetlistItem::class)->orderBy('order');
    }
}
