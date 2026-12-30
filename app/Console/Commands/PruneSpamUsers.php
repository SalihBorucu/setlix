<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class PruneSpamUsers extends Command
{
    protected $signature = 'users:prune-spam
                            {--days=7 : Only consider accounts older than this}
                            {--delete : Actually delete them (default is to list only)}';

    protected $description = 'List (or delete) accounts that never verified their email and never had a band';

    public function handle(): int
    {
        $query = User::query()
            ->whereNull('email_verified_at')
            ->where('created_at', '<', now()->subDays((int) $this->option('days')))
            // Someone whose band was deleted is still a real user.
            ->whereDoesntHave('bands', fn ($bands) => $bands->withTrashed());

        $this->table(
            ['ID', 'Name', 'Email', 'Created'],
            $query->get(['id', 'name', 'email', 'created_at'])->map(fn (User $user) => [
                $user->id, $user->name, $user->email, $user->created_at,
            ])
        );

        if (! $this->option('delete')) {
            $this->info('Nothing deleted. Check the list, then run again with --delete.');

            return self::SUCCESS;
        }

        $this->info("Deleted {$query->delete()} accounts.");

        return self::SUCCESS;
    }
}
