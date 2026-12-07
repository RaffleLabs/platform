<?php

namespace App\Models;

use App\Models\Concerns\UsesCentralConnection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A competition business running its site on RaffleLabs (a tenant). */
class Operator extends Model
{
    use HasFactory, SoftDeletes, UsesCentralConnection;

    public const ROLES = ['owner', 'admin', 'staff'];

    protected $guarded = ['id'];

    protected $hidden = ['payment_settings', 'billing_card_job', 'billing_card_pending_job', 'integrations'];

    protected function casts(): array
    {
        return ['theme' => 'array', 'upsell' => 'array', 'emails' => 'array', 'cash_wallet' => 'boolean', 'integrations' => 'encrypted:array', 'payment_settings' => 'encrypted:array', 'went_live_at' => 'datetime', 'billing_card_added_at' => 'datetime', 'database_provisioned_at' => 'datetime'];
    }

    /** URLs use the slug: /sites/northstar, /admin/operators/northstar. */
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    public function platformFees(): HasMany
    {
        return $this->hasMany(PlatformFee::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function domains(): HasMany
    {
        return $this->hasMany(OperatorDomain::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('role')->withTimestamps();
    }

    public function addons(): BelongsToMany
    {
        return $this->belongsToMany(Addon::class)->withPivot('price_pence_at_purchase')->withTimestamps();
    }

    public function freeHost(): string
    {
        return $this->slug.'.'.config('platform.root_domain');
    }

    /** The address the site is served on: its verified primary domain, or the free address. */
    public function primaryHost(): string
    {
        return $this->primaryHost ??= $this->domains()->whereNotNull('verified_at')->orderByDesc('is_primary')->value('host') ?? $this->freeHost();
    }

    /** Looked up once per request; cleared by refresh() and when domains change. */
    private ?string $primaryHost = null;

    public function refresh()
    {
        $this->primaryHost = null;

        return parent::refresh();
    }

    public function forgetPrimaryHost(): static
    {
        $this->primaryHost = null;

        return $this;
    }

    /** A link to the operator's site: url('/competitions/x'). */
    public function url(string $path = ''): string
    {
        $port = config('platform.site_port');

        return config('platform.site_scheme', 'https').'://'.$this->primaryHost().($port ? ':'.$port : '').'/'.ltrim($path, '/');
    }

    public function hasDatabase(): bool
    {
        return $this->database_provisioned_at !== null;
    }
}
