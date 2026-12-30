<?php

namespace Tests\Feature\Models;

use App\Models\Band;
use App\Models\Song;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SongTest extends TestCase
{
    use RefreshDatabase;

    public function test_can_create_song(): void
    {
        $band = Band::factory()->create();
        $song = Song::factory()->create([
            'band_id' => $band->id
        ]);
        
        $this->assertDatabaseHas('songs', [
            'id' => $song->id,
            'name' => $song->name,
            'band_id' => $band->id
        ]);
    }

    public function test_song_belongs_to_band(): void
    {
        $band = Band::factory()->create();
        $song = Song::factory()->create([
            'band_id' => $band->id
        ]);

        $this->assertEquals($band->id, $song->band->id);
    }

    public function test_can_format_duration(): void
    {
        $song = Song::factory()->create([
            'duration_seconds' => 185 // 3:05
        ]);

        $this->assertEquals('03:05', $song->formatted_duration);
    }

    public function test_song_is_soft_deleted(): void
    {
        $song = Song::factory()->create();
        $songId = $song->id;

        $song->delete();

        $this->assertSoftDeleted('songs', [
            'id' => $songId
        ]);
    }
} 