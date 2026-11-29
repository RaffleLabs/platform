<?php

namespace App\Operators;

use App\Models\Operator;
use App\Models\User;
use App\Tenancy\OperatorDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/** Creates an operator, its owner's account (if new) and its database. Used by the super-admin and sign-up. */
class CreateOperator
{
    /** Addresses that can't be an operator's free subdomain. */
    public const RESERVED_SLUGS = ['app', 'www', 'admin', 'api', 'mail', 'email', 'smtp', 'ftp', 'static', 'cdn', 'assets', 'help',
        'support', 'status', 'blog', 'docs', 'billing', 'dashboard', 'verify', 'rafflelabs', 'verity', 'staging', 'dev', 'test', 'demo'];

    public function __construct(private OperatorDatabase $database) {}

    /**
     * @param  array{name:string, slug:string, contact_email?:?string, billing_model?:string, plan_id?:?int, package_id?:?int, company_number?:?string}  $attributes
     * @param  array{name:string, email:string, password?:?string}|null  $owner  a new or existing user who will own the site
     */
    public function __invoke(array $attributes, ?array $owner = null, bool $sendPasswordLink = false): Operator
    {
        $operator = DB::connection(config('platform.central_connection'))->transaction(function () use ($attributes, $owner, $sendPasswordLink) {
            $operator = Operator::create([
                'name' => $attributes['name'],
                'slug' => Str::lower($attributes['slug']),
                'status' => 'onboarding',
                'billing_model' => $attributes['billing_model'] ?? 'monthly',
                'plan_id' => $attributes['plan_id'] ?? null,
                'package_id' => $attributes['package_id'] ?? null,
                'contact_email' => $attributes['contact_email'] ?? $owner['email'] ?? null,
                'company_number' => $attributes['company_number'] ?? null,
            ]);

            if ($owner !== null) {
                $user = User::where('email', Str::lower($owner['email']))->first();
                $isNew = $user === null;
                $user ??= User::create([
                    'name' => $owner['name'],
                    'email' => Str::lower($owner['email']),
                    'password' => $owner['password'] ?? Str::password(32),
                ]);
                $operator->users()->attach($user->id, ['role' => 'owner']);
                if ($isNew && $sendPasswordLink) {
                    DB::afterCommit(fn () => Password::broker()->sendResetLink(['email' => $user->email]));
                }
            }

            return $operator;
        });

        $this->database->provision($operator);

        return $operator->refresh();
    }
}
