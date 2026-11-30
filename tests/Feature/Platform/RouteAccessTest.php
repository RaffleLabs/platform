<?php

namespace Tests\Feature\Platform;

use App\Models\Operator;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Tests\Concerns\WithOperators;
use Tests\TestCase;

/**
 * Walks every operator-admin and platform-admin route and checks who is turned away: guests, people from another
 * site, too-junior team members and non-staff. A route added later without the right middleware fails here.
 */
class RouteAccessTest extends TestCase
{
    use RefreshDatabase, WithOperators;

    private function app(string $path): string
    {
        return 'http://'.config('platform.app_host').'/'.ltrim($path, '/');
    }

    /** @return list<Route> */
    private function routes(string $prefix): array
    {
        return array_values(array_filter(Router::getRoutes()->getRoutes(), fn (Route $r) => str_starts_with($r->uri(), $prefix)));
    }

    /** Fills in route parameters with values that exist or not; access checks run before the lookup matters. */
    private function path(Route $route, string $slug): string
    {
        return preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => $m[1] === 'operator' ? $slug : ($m[1] === 'page' ? 'terms' : '999999'), $route->uri());
    }

    private function hit(string $method, string $url)
    {
        return match ($method) {
            'GET' => $this->get($url),
            'POST' => $this->post($url),
            'PUT' => $this->put($url),
            'PATCH' => $this->patch($url),
            'DELETE' => $this->delete($url),
        };
    }

    /** @return array{0: string, 1: Route} */
    private function each(string $prefix): \Generator
    {
        foreach ($this->routes($prefix) as $route) {
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                yield [$method, $route];
            }
        }
    }

    private function minimumRole(Route $route): string
    {
        $roles = ['staff' => 0, 'admin' => 1, 'owner' => 2];
        $min = 'staff';
        foreach ($route->gatherMiddleware() as $m) {
            if (is_string($m) && str_starts_with($m, 'operator.admin:')) {
                $r = substr($m, strlen('operator.admin:'));
                $min = $roles[$r] > $roles[$min] ? $r : $min;
            }
        }

        return $min;
    }

    public function test_guests_are_sent_to_log_in_everywhere(): void
    {
        $mine = $this->makeOperator(['slug' => 'mine']);
        $checked = 0;
        foreach ([...$this->each('sites/{operator}'), ...$this->each('admin')] as [$method, $route]) {
            $res = $this->hit($method, $this->app($this->path($route, $mine->slug)));
            $this->assertTrue($res->isRedirect() && str_contains($res->headers->get('Location'), '/login'), "{$method} {$route->uri()} let a guest through ({$res->status()})");
            $checked++;
        }
        $this->assertGreaterThan(60, $checked);
    }

    public function test_nobody_reaches_another_operators_admin(): void
    {
        $mine = $this->makeOperator(['slug' => 'mine']);
        $theirs = $this->makeOperator(['slug' => 'theirs']);
        $owner = User::factory()->create();
        $mine->users()->attach($owner, ['role' => 'owner']);
        $this->actingAs($owner);

        foreach ($this->each('sites/{operator}') as [$method, $route]) {
            $res = $this->hit($method, $this->app($this->path($route, $theirs->slug)));
            $this->assertSame(403, $res->status(), "{$method} {$route->uri()} let another operator's owner in");
        }
    }

    public function test_team_roles_are_enforced(): void
    {
        $site = $this->makeOperator(['slug' => 'site']);
        $staff = User::factory()->create();
        $admin = User::factory()->create();
        $site->users()->attach($staff, ['role' => 'staff']);
        $site->users()->attach($admin, ['role' => 'admin']);
        $refused = ['staff' => 0, 'admin' => 0];

        foreach ($this->each('sites/{operator}') as [$method, $route]) {
            $min = $this->minimumRole($route);
            foreach (['staff' => $staff, 'admin' => $admin] as $role => $user) {
                $shouldRefuse = ['staff' => 0, 'admin' => 1, 'owner' => 2][$min] > ['staff' => 0, 'admin' => 1][$role];
                $status = $this->actingAs($user)->hit($method, $this->app($this->path($route, $site->slug)))->getStatusCode();
                if ($shouldRefuse) {
                    $this->assertSame(403, $status, "{$method} {$route->uri()} (needs {$min}) let {$role} in");
                    $refused[$role]++;
                } else {
                    $this->assertNotSame(403, $status, "{$method} {$route->uri()} refused {$role}");
                }
            }
        }
        $this->assertGreaterThan(20, $refused['staff']);
        $this->assertGreaterThan(0, $refused['admin']);
    }

    public function test_only_rafflelabs_staff_reach_the_platform_admin(): void
    {
        $owner = User::factory()->create();
        $this->makeOperator(['slug' => 'site'])->users()->attach($owner, ['role' => 'owner']);
        $this->actingAs($owner);

        foreach ($this->each('admin') as [$method, $route]) {
            $res = $this->hit($method, $this->app($this->path($route, 'site')));
            $this->assertContains($res->status(), [403, 404], "{$method} {$route->uri()} let an operator into the platform admin");
        }
        $this->assertFalse(in_array('platform_role', (new User)->getFillable(), true), 'platform_role must not be mass-assignable');
    }
}
