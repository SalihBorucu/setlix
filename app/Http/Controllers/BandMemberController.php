<?php

namespace App\Http\Controllers;

use App\Mail\BandInvitationMail;
use App\Models\Band;
use App\Models\BandInvitation;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Illuminate\Support\Facades\DB;

class BandMemberController extends Controller
{
    public function index(Band $band)
    {
        $this->authorize('view', $band);

        $isAdmin = $band->isAdmin(auth()->user());

        return Inertia::render('Bands/Members/Index', [
            'band' => $band,
            'members' => $band->members()->get()->map(function ($member) {
                return [
                    'id' => $member->id,
                    'name' => $member->name,
                    'email' => $member->email,
                    'avatar' => $member->avatar,
                    'role' => $member->pivot->role,
                ];
            }),
            // Whoever holds an invitation link can use it, so these are for admins only.
            'pendingInvitations' => ! $isAdmin ? [] : $band->invitations()
                ->whereNull('accepted_at')
                ->where('expires_at', '>', now())
                ->get()
                ->map(function ($invitation) {
                    return [
                        'id' => $invitation->id,
                        'email' => $invitation->email,
                        'role' => $invitation->role,
                        'created_at' => $invitation->created_at->diffForHumans(),
                        'url' => route('invitations.accept', $invitation->token),
                    ];
                }),
            'isAdmin' => $isAdmin,
        ]);
    }

    public function invite(Request $request, Band $band)
    {
        $this->authorize('update', $band);

        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'role' => ['required', 'in:member,admin'],
        ]);

        // Check member limit
        if ($band->members()->count() >= 50) {
            return back()->withErrors(['error' => 'Band has reached the maximum member limit of 50.']);
        }

        // Check active invitations limit
        $activeInvitationsCount = $band->invitations()
            ->whereNull('accepted_at')
            ->where('expires_at', '>', now())
            ->count();

        if ($activeInvitationsCount >= 10) {
            return back()->withErrors(['error' => 'Maximum of 10 pending invitations allowed.']);
        }

        // Check if user is already a member
        if ($band->members()->where('email', $validated['email'])->exists()) {
            return back()->withErrors(['email' => 'This user is already a member of the band.']);
        }

        // Check for existing invitation
        if ($band->invitations()
            ->where('email', $validated['email'])
            ->whereNull('accepted_at')
            ->where('expires_at', '>', now())
            ->exists()) {
            return back()->withErrors(['email' => 'An invitation has already been sent to this email.']);
        }

        // Check invitation history and cooldown
        $lastInvitation = DB::table('band_invitation_history')
            ->where('band_id', $band->id)
            ->where('email', $validated['email'])
            ->orderBy('invited_at', 'desc')
            ->first();

        if ($lastInvitation && now()->subHours(24)->lt($lastInvitation->invited_at)) {
            return back()->withErrors(['email' => 'Please wait 24 hours before sending another invitation to this email.']);
        }

        // Record invitation attempt
        DB::table('band_invitation_history')->insert([
            'band_id' => $band->id,
            'email' => $validated['email'],
            'invited_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // An expired or used invitation would block a new one (band_id + email is unique).
        $band->invitations()->where('email', $validated['email'])->delete();
        $invitation = $band->invitations()->create($validated);

        // Send invitation email
        Mail::to($validated['email'])->send(new BandInvitationMail($invitation));

        return back()->with('success', 'Invitation sent successfully.');
    }

    public function remove(Band $band, User $member)
    {
        $this->authorize('update', $band);

        // Prevent removing the last admin
        if ($band->isAdmin($member) && $band->admins()->count() === 1) {
            return back()->withErrors(['error' => 'Cannot remove the last admin.']);
        }

        $band->members()->detach($member->id);

        return back()->with('success', 'Member removed successfully.');
    }

    public function cancelInvitation(Band $band, BandInvitation $invitation)
    {
        $this->authorize('update', $band);

        $invitation->delete();

        return back()->with('success', 'Invitation cancelled successfully.');
    }

    public function acceptInvitation(Request $request, string $token): RedirectResponse
    {
        $invitation = BandInvitation::with('band')
            ->where('token', $token)
            ->where('expires_at', '>', now())
            ->firstOrFail();
        $band = $invitation->band ?? abort(404);

        $user = $request->user();

        if (! $user) {
            $invited = User::where('email', $invitation->email)->first();

            // Band admins can see this link, so it must never log anyone in to an account that
            // already has an owner. The one exception is the password-less account this same
            // invitation created: link previews and mail scanners often open the link first.
            $createdByThisInvitation = $invitation->accepted_at && $invited && ! $invited->password_set;

            if ($invited && ! $createdByThisInvitation) {
                return redirect()->guest(route('login'));
            }

            $user = $invited ?? $this->createInvitedUser($invitation);
            Auth::login($user);
        }

        if (strcasecmp($user->email, $invitation->email) !== 0) {
            return redirect()->route('dashboard')
                ->with('error', 'This invitation was sent to a different email address.');
        }

        // Only the emailed link is signed, so this visitor has access to the inbox.
        if ($request->hasValidSignature() && ! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }

        if (! $band->hasMember($user)) {
            // Used once already, and they have since left or been removed.
            abort_if($invitation->accepted_at !== null, 404);

            DB::transaction(function () use ($band, $user, $invitation) {
                $band->members()->attach($user, ['role' => $invitation->role]);
                $invitation->update(['accepted_at' => now()]);
            });
        }

        if (! $user->password_set) {
            return redirect()->route('profile.complete')
                ->with('success', "Welcome to {$band->name}! Please complete your profile setup.");
        }

        return redirect()->route('bands.show', $band)
            ->with('success', "You are a member of {$band->name}.");
    }

    private function createInvitedUser(BandInvitation $invitation): User
    {
        return User::create([
            'name' => Str::before($invitation->email, '@'), // until they complete their profile
            'email' => $invitation->email,
            'password' => Str::random(32),
            'password_set' => false,
        ]);
    }
}
