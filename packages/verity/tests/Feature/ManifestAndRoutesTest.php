<?php

namespace RaffleLabs\Verity\Tests\Feature;

use RaffleLabs\Verity\Support\CodeFingerprint;
use RaffleLabs\Verity\Tests\TestCase;

/**
 * SOURCE-MANIFEST.txt is the reviewed source at this tag: what a client site reports (verity:check,
 * Verity::fingerprint(), every draw.completed) must be what the manifest says.
 */
class ManifestAndRoutesTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('verity.routes.enabled', true);
        $app['config']->set('verity.routes.middleware', []);
    }

    public function test_the_committed_manifest_is_the_code_in_this_tree(): void
    {
        $this->assertSame([], CodeFingerprint::manifestMismatches(), 'run node tools/manifest/manifest.mjs --write');
        $manifest = (string) file_get_contents(CodeFingerprint::root().'/SOURCE-MANIFEST.txt');
        $fp = CodeFingerprint::current();
        $this->assertMatchesRegularExpression('/## engine:.*\nfingerprint '.$fp['engine_sha256'].'\n/', $manifest);
        $this->assertMatchesRegularExpression('/## draw-path:.*\nfingerprint '.$fp['draw_path_sha256'].'\n/', $manifest);
        $this->assertStringContainsString(CodeFingerprint::version(), $manifest);
        $this->assertSame('verity-v4.1.0', CodeFingerprint::version());
    }

    public function test_every_draw_path_file_exists(): void
    {
        foreach (CodeFingerprint::DRAW_PATH as $path) {
            $this->assertFileExists(CodeFingerprint::root().'/'.$path);
        }
    }

    public function test_the_optional_routes_serve_the_record_and_the_audit_events(): void
    {
        $c = $this->verity()->publish(['title' => 'Routes', 'max_tickets' => 10, 'closes_at' => now()->addDay()], [['name' => 'P']]);
        $this->verity()->addEntries($c, 'x', 3);
        $this->getJson("/verity/competitions/{$c->ref}/verification")->assertOk()->assertJsonPath('data.competition.ref', $c->ref)
            ->assertJsonPath('data.verity.revealed_seed', null);
        $this->getJson("/verity/audit?competition={$c->ref}")->assertOk()->assertJsonCount(2, 'data.events');
        $this->getJson('/verity/competitions/NOPE/verification')->assertNotFound();
        $draft = $this->verity()->publish(['title' => 'Draft', 'max_tickets' => 10, 'closes_at' => now()->addDay()], [], [], false);
        $this->getJson("/verity/competitions/{$draft->ref}/verification")->assertNotFound();
    }
}
