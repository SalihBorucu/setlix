<?php

namespace Tests\Feature;

use App\Models\Band;
use App\Models\BandInvitation;
use App\Models\Setlist;
use App\Models\Song;
use App\Models\SongFile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    private User $attacker;
    private Band $attackerBand;
    private User $victim;
    private Band $victimBand;
    private Song $victimSong;
    private Setlist $victimSetlist;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->attacker, $this->attackerBand] = $this->bandWithAdmin();
        [$this->victim, $this->victimBand] = $this->bandWithAdmin();
        $this->victimSong = Song::factory()->create(['band_id' => $this->victimBand->id]);
        $this->victimSetlist = Setlist::create([
            'band_id' => $this->victimBand->id,
            'name' => 'Private setlist',
            'total_duration' => 100,
            'target_duration' => 1000,
        ]);
    }

    private function bandWithAdmin(): array
    {
        $user = User::factory()->create();
        $band = Band::factory()->create();
        $band->members()->attach($user, ['role' => 'admin']);

        return [$user, $band];
    }

    private function invite(string $email, ?Band $band = null): BandInvitation
    {
        return ($band ?? $this->attackerBand)->invitations()->create(['email' => $email, 'role' => 'member']);
    }

    private function registration(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Real Person',
            'email' => 'real@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ], $overrides);
    }

    public function test_debug_login_route_does_not_exist(): void
    {
        $this->get('/test')->assertNotFound();
    }

    public function test_invitation_link_does_not_log_visitor_in_as_existing_user(): void
    {
        $invitation = $this->invite($this->victim->email);

        $this->get(route('invitations.accept', $invitation->token))->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_existing_user_can_accept_invitation_after_logging_in(): void
    {
        $invitation = $this->invite($this->victim->email);
        $url = route('invitations.accept', $invitation->token);

        $this->get($url);
        $this->post('/login', ['email' => $this->victim->email, 'password' => 'password'])->assertRedirect($url);
        $this->get($url)->assertRedirect(route('bands.show', $this->attackerBand));

        $this->assertTrue($this->attackerBand->hasMember($this->victim));
    }

    public function test_invitation_opened_first_by_a_link_preview_still_works_for_the_real_person(): void
    {
        $url = route('invitations.accept', $this->invite('new@example.com')->token);

        $this->get($url)->assertRedirect(route('profile.complete'));
        auth()->logout();

        $this->get($url)->assertRedirect(route('profile.complete'));
        $this->assertAuthenticatedAs(User::firstWhere('email', 'new@example.com'));
    }

    public function test_used_invitation_cannot_log_in_once_the_account_has_a_password(): void
    {
        $invitation = $this->invite('new@example.com');
        $url = route('invitations.accept', $invitation->token);
        $this->get($url);
        User::firstWhere('email', 'new@example.com')->update(['password' => 'chosen-password', 'password_set' => true]);
        auth()->logout();

        $this->get($url)->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_another_bands_invitation_cannot_log_in_to_a_passwordless_account(): void
    {
        $this->get(route('invitations.accept', $this->invite('new@example.com', $this->victimBand)->token));
        auth()->logout();

        $this->get(route('invitations.accept', $this->invite('new@example.com')->token))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_removed_member_cannot_rejoin_with_a_used_invitation(): void
    {
        $url = route('invitations.accept', $this->invite($this->victim->email)->token);
        $this->actingAs($this->victim)->get($url)->assertRedirect(route('bands.show', $this->attackerBand));
        $this->attackerBand->members()->detach($this->victim);

        $this->get($url)->assertNotFound();
        $this->assertFalse($this->attackerBand->hasMember($this->victim));
    }

    public function test_plain_members_cannot_see_invitation_links(): void
    {
        $member = User::factory()->create();
        $this->attackerBand->members()->attach($member, ['role' => 'member']);
        $this->invite('future-admin@example.com');

        $this->actingAs($member)->get(route('bands.members.index', $this->attackerBand))
            ->assertInertia(fn ($page) => $page->has('pendingInvitations', 0));
        $this->actingAs($this->attacker)->get(route('bands.members.index', $this->attackerBand))
            ->assertInertia(fn ($page) => $page->has('pendingInvitations', 1));
    }

    public function test_invitation_email_carries_the_signed_link(): void
    {
        $html = (new \App\Mail\BandInvitationMail($this->invite('x@example.com')))->render();

        $this->assertStringContainsString('signature=', $html);
    }

    public function test_prune_spam_only_deletes_unverified_accounts_that_never_had_a_band(): void
    {
        $old = ['created_at' => now()->subDays(8)];
        $spam = User::factory()->unverified()->create($old);
        $recent = User::factory()->unverified()->create();
        $verified = User::factory()->create($old);
        $hadBand = User::factory()->unverified()->create($old);
        $band = Band::factory()->create();
        $band->members()->attach($hadBand, ['role' => 'admin']);
        $band->delete();

        $this->artisan('users:prune-spam')->assertSuccessful();
        $this->assertModelExists($spam);

        $this->artisan('users:prune-spam --delete')->assertSuccessful();
        $this->assertModelMissing($spam);
        foreach ([$recent, $verified, $hadBand] as $user) {
            $this->assertModelExists($user);
        }
    }

    public function test_only_the_emailed_invitation_link_verifies_the_email(): void
    {
        $this->get(route('invitations.accept', $this->invite('copied@example.com')->token));
        $this->assertNull(User::firstWhere('email', 'copied@example.com')->email_verified_at);
        auth()->logout();

        $this->get(URL::signedRoute('invitations.accept', ['token' => $this->invite('emailed@example.com')->token]));
        $this->assertNotNull(User::firstWhere('email', 'emailed@example.com')->email_verified_at);
    }

    public function test_cannot_reach_another_bands_records_through_own_band(): void
    {
        $file = SongFile::create([
            'song_id' => $this->victimSong->id, 'type' => 'notes', 'file_path' => 'x.pdf',
            'original_filename' => 'x.pdf', 'file_size' => 1,
        ]);
        $ownSong = Song::factory()->create(['band_id' => $this->attackerBand->id]);
        $invitation = $this->invite('someone@example.com', $this->victimBand);
        $band = $this->attackerBand;

        $this->actingAs($this->attacker);

        $this->get(route('setlists.show', [$band, $this->victimSetlist]))->assertNotFound();
        $this->get(route('setlists.export', [$band, $this->victimSetlist]))->assertNotFound();
        $this->post(route('setlists.duplicate', [$band, $this->victimSetlist]))->assertNotFound();
        $this->delete(route('setlists.destroy', [$band, $this->victimSetlist]))->assertNotFound();
        $this->get(route('songs.show', [$band, $this->victimSong]))->assertNotFound();
        $this->delete(route('songs.destroy', [$band, $this->victimSong]))->assertNotFound();
        $this->get(route('songs.files.download', [$band, $ownSong, $file]))->assertNotFound();
        $this->delete(route('songs.files.destroy', [$band, $ownSong, $file]))->assertNotFound();
        $this->delete(route('bands.members.cancel-invitation', [$band, $invitation]))->assertNotFound();
    }

    public function test_cannot_write_songs_or_setlists_into_another_band(): void
    {
        $this->actingAs($this->attacker);
        $song = ['band_id' => $this->victimBand->id, 'name' => 'Injected', 'duration_seconds' => 60];
        $item = [['type' => 'break', 'title' => 'x', 'duration_seconds' => 10]];

        $this->post(route('songs.store', $this->victimBand), $song)->assertForbidden();
        $this->patch(route('songs.update', [$this->victimBand, $this->victimSong]), $song)->assertForbidden();

        // A band_id in the body must not redirect the write away from the band in the URL.
        $this->post(route('songs.store', $this->attackerBand), $song);
        $this->assertDatabaseMissing('songs', ['band_id' => $this->victimBand->id, 'name' => 'Injected']);
        $this->assertDatabaseHas('songs', ['band_id' => $this->attackerBand->id, 'name' => 'Injected']);

        $this->put(route('setlists.update', [$this->victimBand, $this->victimSetlist]), [
            'band_id' => $this->attackerBand->id, 'name' => 'Hijacked', 'items' => $item, 'total_duration' => 10,
        ])->assertForbidden();
    }

    public function test_setlist_cannot_reference_another_bands_song(): void
    {
        $this->actingAs($this->attacker)->post(route('setlists.store', $this->attackerBand), [
            'band_id' => $this->attackerBand->id,
            'name' => 'Peek',
            'total_duration' => 60,
            'items' => [['type' => 'song', 'song_id' => $this->victimSong->id, 'duration_seconds' => 60]],
        ])->assertSessionHasErrors('items.0.song_id');
    }

    public function test_public_setlist_does_not_leak_private_fields(): void
    {
        $this->victimSong->update(['notes' => 'private note']);
        $this->victimSetlist->update(['is_public' => true, 'public_slug' => 'abc']);

        $this->get(route('public.setlist.show', 'abc'))->assertOk()
            ->assertInertia(fn ($page) => $page
                ->missing('setlist.band')
                ->missing('setlist.band_id')
                ->missing('availableSongs.0.notes')
                ->has('availableSongs.0.name'));
    }

    public function test_registration_rejects_adverts_in_the_name(): void
    {
        Notification::fake();

        foreach ([
            '🎰15k TL bonusunu kacirma, simdi yatirim yap! https://ibit.ly/oFp_Z 🎰',
            'Win big ibit.ly/oFp_Z',
            'www.casino.example',
        ] as $name) {
            $this->post('/register', $this->registration(['name' => $name]))->assertSessionHasErrors('name');
        }

        $this->assertGuest();
        Notification::assertNothingSent();
    }

    public function test_registration_honeypot_blocks_bots(): void
    {
        Notification::fake();

        $this->post('/register', $this->registration(['homepage' => 'https://spam.example']))
            ->assertSessionHasErrors('homepage');

        $this->assertDatabaseMissing('users', ['email' => 'real@example.com']);
        Notification::assertNothingSent();
    }

    public function test_registration_is_rate_limited(): void
    {
        foreach (range(1, 5) as $i) {
            $this->post('/register', $this->registration(['email' => "bot{$i}@example.com"]));
            auth()->logout();
        }

        $this->post('/register', $this->registration(['email' => 'bot6@example.com']))->assertTooManyRequests();
    }

    public function test_band_name_cannot_carry_a_link(): void
    {
        $this->actingAs($this->attacker)
            ->post(route('bands.store'), ['name' => 'Free money https://spam.example', 'description' => null])
            ->assertSessionHasErrors('name');

        $this->post(route('bands.store'), ['name' => 'will.i.am & AC/DC feat. Mr.Big', 'description' => null])
            ->assertSessionHasNoErrors();
    }

    public function test_unverified_user_cannot_send_invitations(): void
    {
        Mail::fake();
        $this->attacker->forceFill(['email_verified_at' => null])->save();

        $this->actingAs($this->attacker)
            ->post(route('bands.members.invite', $this->attackerBand), ['email' => 'x@example.com', 'role' => 'member'])
            ->assertRedirect(route('verification.notice'));

        Mail::assertNothingSent();
    }

    public function test_forgot_password_does_not_reveal_whether_an_account_exists(): void
    {
        $known = $this->post('/forgot-password', ['email' => $this->victim->email]);
        $unknown = $this->post('/forgot-password', ['email' => 'nobody@example.com']);

        $unknown->assertSessionHasNoErrors();
        $this->assertSame($known->getSession()->get('status'), $unknown->getSession()->get('status'));
    }

    public function test_shared_user_props_exclude_internal_fields(): void
    {
        $this->victim->forceFill(['detected_ip' => '203.0.113.9'])->save();

        $this->actingAs($this->victim)->get('/profile')
            ->assertInertia(fn ($page) => $page->has('auth.user.email')->missing('auth.user.detected_ip')->missing('auth.user.stripe_id'));
    }

    public function test_deleting_a_song_keeps_setlists_that_have_other_songs(): void
    {
        $other = Song::factory()->create(['band_id' => $this->victimBand->id]);
        foreach ([$this->victimSong, $other] as $order => $song) {
            $this->victimSetlist->items()->create([
                'type' => 'song', 'song_id' => $song->id, 'duration_seconds' => 50, 'order' => $order,
            ]);
        }

        $this->actingAs($this->victim)
            ->delete(route('songs.destroy', [$this->victimBand, $this->victimSong]))
            ->assertSessionMissing('error');

        $this->assertNotSoftDeleted($this->victimSetlist);
        $this->assertSame([$other->id], $this->victimSetlist->items()->pluck('song_id')->all());
        $this->assertSame(50, $this->victimSetlist->fresh()->total_duration);
    }
}
