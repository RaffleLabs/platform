<?php

namespace App\Console\Commands;

use App\Models\Operator;
use App\Models\User;
use Database\Seeders\DemoSiteSeeder;
use Illuminate\Console\Command;

/**
 * For staging: makes an account someone registered themselves a super-admin and the owner of the Northstar demo
 * site, with demo competitions. No demo passwords are created, so nothing guessable sits on a public server.
 */
class StagingDemo extends Command
{
    protected $signature = 'platform:demo {email : An account that already exists (register it first)}';

    protected $description = 'Make an existing account a super-admin and owner of the Northstar demo site';

    public function handle(): int
    {
        if (app()->isProduction()) {
            $this->error('Not on production.');

            return self::FAILURE;
        }
        $user = User::where('email', $this->argument('email'))->first();
        if ($user === null) {
            $this->error('No account with that email. Register it first, then run this again.');

            return self::FAILURE;
        }
        $user->forceFill(['platform_role' => 'owner'])->save();

        $operator = Operator::firstOrCreate(['slug' => 'northstar'], ['name' => 'Northstar Prizes', 'status' => 'live', 'contact_email' => $user->email]);
        $operator->users()->syncWithoutDetaching([$user->id => ['role' => 'owner']]);
        $this->call('db:seed', ['--class' => DemoSiteSeeder::class, '--force' => true]);

        $this->info("{$user->email} is a super-admin and owns {$operator->url('/')} (admin at /sites/{$operator->slug}).");

        return self::SUCCESS;
    }
}
