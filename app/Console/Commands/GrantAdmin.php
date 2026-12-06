<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

/** Platform admin rights are only granted from the server, never from the web. */
class GrantAdmin extends Command
{
    protected $signature = 'admin:grant {email : The user\'s email address} {--revoke : Remove admin rights instead} {--role=owner : owner (everything) or support (no prices, settings or money)}';

    protected $description = 'Give a user platform admin access (or take it away with --revoke)';

    public function handle(): int
    {
        $user = User::where('email', $this->argument('email'))->first();

        if (! $user) {
            $this->error('No user with that email. They need to register first.');

            return self::FAILURE;
        }

        if (! in_array($this->option('role'), ['owner', 'support'], true)) {
            $this->error('--role must be owner or support.');

            return self::FAILURE;
        }

        $user->forceFill([
            'is_admin' => ! $this->option('revoke'),
            'admin_role' => ! $this->option('revoke') && $this->option('role') === 'support' ? 'support' : null,
        ])->save();

        $this->info($user->is_admin
            ? "{$user->name} is now a platform admin ({$user->adminRoleLabel()}). Open ".route('admin.overview')
            : "{$user->name} is no longer a platform admin.");

        return self::SUCCESS;
    }
}
