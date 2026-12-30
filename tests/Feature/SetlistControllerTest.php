<?php

namespace Tests\Feature;

use App\Models\Band;
use App\Models\User;
use App\Models\Song;
use App\Models\Setlist;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SetlistControllerTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $member;
    private Band $band;
    private Setlist $setlist;
    private array $songs;

    protected function setUp(): void
    {
        parent::setUp();
        
        // Create test users and band
        $this->admin = User::factory()->create();
        $this->member = User::factory()->create();
        $this->band = Band::factory()->create();
        
        // Set up relationships
        $this->band->members()->attach($this->admin, ['role' => 'admin']);
        $this->band->members()->attach($this->member, ['role' => 'member']);
        
        // Create test songs
        $this->songs = Song::factory(3)->create([
            'band_id' => $this->band->id
        ])->toArray();
        
        // Create a test setlist
        $this->setlist = Setlist::create([
            'band_id' => $this->band->id,
            'name' => 'Test Setlist',
            'description' => 'Test Description',
            'total_duration' => 600
        ]);

        // Add songs to setlist
        foreach ($this->songs as $index => $song) {
            $this->setlist->items()->create([
                'type' => 'song',
                'song_id' => $song['id'],
                'duration_seconds' => $song['duration_seconds'],
                'order' => $index,
                'notes' => "Note for song {$index}"
            ]);
        }
    }

    public function test_member_can_view_setlists_index(): void
    {
        $response = $this
            ->actingAs($this->member)
            ->get(route('setlists.index', $this->band));

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Setlists/Index')
            ->has('setlists')
            ->has('band')
            ->where('isAdmin', false)
        );
    }

    private function payload(array $songs, string $name): array
    {
        return [
            'name' => $name,
            'description' => 'New Description',
            'items' => array_map(fn ($song) => [
                'type' => 'song', 'song_id' => $song['id'], 'duration_seconds' => $song['duration_seconds'],
            ], $songs),
            'total_duration' => array_sum(array_column($songs, 'duration_seconds')),
        ];
    }

    public function test_admin_can_create_setlist(): void
    {
        $payload = $this->payload($this->songs, 'New Setlist');
        $payload['items'][] = ['type' => 'break', 'title' => 'Bar break', 'duration_seconds' => 600];

        $this->actingAs($this->admin)->post(route('setlists.store', $this->band), $payload)->assertRedirect();

        $setlist = Setlist::latest('id')->first();
        $this->assertSame('New Setlist', $setlist->name);
        $this->assertSame($this->band->id, $setlist->band_id);
        $this->assertSame([...array_column($this->songs, 'id'), null], $setlist->items->pluck('song_id')->all());
        $this->assertSame([0, 1, 2, 3], $setlist->items->pluck('order')->all());
        $this->assertSame('Bar break', $setlist->items->last()->title);
    }

    public function test_admin_can_duplicate_setlist(): void
    {
        $this->actingAs($this->admin)->post(route('setlists.duplicate', [$this->band, $this->setlist]))->assertRedirect();

        $copy = Setlist::latest('id')->first();
        $this->assertSame('Test Setlist (Copied)', $copy->name);
        $this->assertSame(array_column($this->songs, 'id'), $copy->items->pluck('song_id')->all());
        $this->assertSame('Note for song 1', $copy->items[1]->notes);
        $this->assertCount(3, $this->setlist->items()->get());
    }

    public function test_member_can_download_pdf(): void
    {
        $response = $this->actingAs($this->member)->get(route('setlists.export', [$this->band, $this->setlist]));

        $response->assertOk()->assertHeader('content-type', 'application/pdf')->assertDownload();
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_client_can_submit_shared_setlist_once(): void
    {
        $this->setlist->update(['is_public' => true, 'public_slug' => 'abc', 'target_duration' => 1000]);
        $url = route('public.setlist.submit', 'abc');
        $song = ['type' => 'song', 'song_id' => $this->songs[2]['id'], 'title' => null, 'duration_seconds' => 200, 'notes' => null, 'order' => 0];
        $client = ['client_name' => 'Client', 'client_email' => 'client@example.com'];

        $this->post($url, $client + ['items' => [['duration_seconds' => 1001] + $song]])->assertSessionHasErrors('duration');
        $this->post($url, $client + ['items' => [['song_id' => Song::factory()->create()->id] + $song]])->assertSessionHasErrors('items.0.song_id');
        $this->post($url, $client + ['items' => [$song]])->assertOk();
        $this->post($url, $client + ['items' => [$song]])->assertNotFound();

        $this->assertSame([$this->songs[2]['id']], $this->setlist->items()->pluck('song_id')->all());
        $this->assertSame(200, $this->setlist->fresh()->total_duration);
    }

    public function test_member_cannot_create_setlist(): void
    {
        $response = $this
            ->actingAs($this->member)
            ->post(route('setlists.store', $this->band), [
                'band_id' => $this->band->id,
                'name' => 'New Setlist',
                'song_order' => []
            ]);

        $response->assertForbidden();
    }

    public function test_member_can_view_setlist(): void
    {
        $response = $this
            ->actingAs($this->member)
            ->get(route('setlists.show', [$this->band, $this->setlist]));

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Setlists/Show')
            ->has('setlist.items', 3)
            ->has('band')
            ->where('isAdmin', false)
        );
    }

    public function test_admin_can_update_setlist(): void
    {
        $reversed = array_reverse($this->songs);

        $this->actingAs($this->admin)
            ->put(route('setlists.update', [$this->band, $this->setlist]), $this->payload($reversed, 'Updated Setlist'))
            ->assertRedirect();

        $this->assertSame('Updated Setlist', $this->setlist->fresh()->name);
        $this->assertSame(array_column($reversed, 'id'), $this->setlist->items()->pluck('song_id')->all());
    }

    public function test_member_cannot_update_setlist(): void
    {
        $response = $this
            ->actingAs($this->member)
            ->put(route('setlists.update', [$this->band, $this->setlist]), [
                'band_id' => $this->band->id,
                'name' => 'Updated Setlist'
            ]);

        $response->assertForbidden();
    }

    public function test_admin_can_delete_setlist(): void
    {
        $response = $this
            ->actingAs($this->admin)
            ->delete(route('setlists.destroy', [$this->band, $this->setlist]));

        $response->assertRedirect();
        $this->assertSoftDeleted($this->setlist);
    }

    public function test_member_cannot_delete_setlist(): void
    {
        $response = $this
            ->actingAs($this->member)
            ->delete(route('setlists.destroy', [$this->band, $this->setlist]));

        $response->assertForbidden();
        $this->assertDatabaseHas('setlists', ['id' => $this->setlist->id]);
    }

    public function test_setlist_requires_valid_data(): void
    {
        $response = $this
            ->actingAs($this->admin)
            ->post(route('setlists.store', $this->band), [
                'band_id' => $this->band->id,
                'name' => '', // Invalid: empty name
                'items' => [['type' => 'song', 'song_id' => 999999, 'duration_seconds' => 10]]
            ]);

        $response->assertSessionHasErrors(['name', 'items.0.song_id']);
    }
}
