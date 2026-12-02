<?php

namespace Database\Seeders;

use App\Competitions\PublishCompetition;
use App\Models\Operator;
use App\Models\Tenant\Category;
use App\Models\Tenant\Competition;
use App\Tenancy\OperatorDatabase;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/** Local and staging (platform:demo): a demo operator's database with categories and a few competitions (published on the local beacon). */
class DemoSiteSeeder extends Seeder
{
    public function run(): void
    {
        $operator = Operator::where('slug', 'northstar')->firstOrFail();
        $db = app(OperatorDatabase::class);
        $db->provision($operator);

        $db->run($operator, function () {
            if (Competition::exists()) {
                return;
            }
            $cats = collect(['Cars', 'Cash', 'Tech', 'Watches'])->mapWithKeys(fn ($n, $i) => [$n => Category::create(['name' => $n, 'slug' => Str::slug($n), 'sort_order' => $i])]);

            // Competitions without instant wins first: instant-win ones may never be the majority (prize draw code 1.10).
            $demo = [
                ['Audi RS3 or £40,000', 'Cars', 249, 9999, 7, [['end', 'Audi RS3 Sportback', 4_500_000, 1]], true],
                ['Rolex Submariner', 'Watches', 199, 6999, 10, [['end', 'Rolex Submariner Date', 1_200_000, 1]], false],
                ['£5,000 Tax-Free Cash', 'Cash', 99, 4999, 3, [['end', '£5,000 cash', 500_000, 1], ['instant', '£10 site credit', 1000, 50]], false],
                ['PS5 Pro Bundle', 'Tech', 49, 1999, 2, [['end', 'PS5 Pro + 2 games', 80_000, 1], ['instant', '£5 site credit', 500, 25]], false],
            ];
            foreach ($demo as [$title, $cat, $price, $tickets, $days, $prizes, $featured]) {
                $c = Competition::create([
                    'title' => $title, 'slug' => Str::slug(str_replace('£', '', $title)), 'category_id' => $cats[$cat]->id,
                    'ticket_price_pence' => $price, 'max_tickets' => $tickets, 'closes_at' => now()->addDays($days)->setTime(20, 0),
                    'is_featured' => $featured, 'description' => "Win the {$title}. Every entry is a fair chance, drawn by Verity.",
                ]);
                foreach ($prizes as $i => [$kind, $name, $value, $qty]) {
                    $c->prizes()->create(['kind' => $kind, 'prize_type' => str_contains($name, 'credit') ? 'credit' : 'item', 'name' => $name, 'value_pence' => $value, 'quantity' => $qty, 'position' => $i]);
                }
                app(PublishCompetition::class)($c);
            }
            Competition::where('slug', 'rolex-submariner')->update(['bundles' => [['quantity' => 10, 'price_pence' => 1500], ['quantity' => 25, 'price_pence' => 3500]]]);
            Competition::where('slug', '5000-tax-free-cash')->update(['sale_price_pence' => 79, 'sale_ends_at' => now()->addDays(2)]);
            Competition::create(['title' => 'Draft: Tesla Model 3', 'slug' => 'tesla-model-3', 'category_id' => $cats['Cars']->id]);
        });
    }
}
