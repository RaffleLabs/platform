<?php

namespace Tests\Feature\Admin;

use App\Models\Enquiry;
use App\Models\Operator;
use App\Models\PlatformFee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class PlatformOverviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_overview_shows_sales_from_the_fee_ledger_and_what_needs_attention(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['platform_role' => 'owner'])->save();
        $op = Operator::create(['name' => 'Acme Prizes', 'slug' => 'acme', 'status' => 'live', 'contact_email' => 'a@example.com']);
        PlatformFee::create(['operator_id' => $op->id, 'order_reference' => 'ORD-1', 'order_total_pence' => 2500, 'fee_pence' => 25, 'charged_at' => now()->subDay()]);
        Enquiry::create(['type' => 'contact', 'first_name' => 'Jo', 'email' => 'jo@example.com']);

        $this->actingAs($admin)
            ->get('/admin')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('admin/overview')
                ->where('dashboard.headline.live', 1)
                ->where('dashboard.headline.sales_30d', 2500)
                ->where('dashboard.top.0.name', 'Acme Prizes')
                ->where('dashboard.top.0.sales_pence', 2500)
                ->where('dashboard.needs.0.title', '1 enquiry waiting'));
    }
}
