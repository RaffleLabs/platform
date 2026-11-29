<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Competition;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;
use RaffleLabs\Verity\Engine\VerityException;
use RaffleLabs\Verity\Facades\Verity;

/** The public verification page and the live draw page for a competition, by its Verity reference. */
class DrawController extends Controller
{
    public function verify(string $ref): View
    {
        return view('storefront.verify', ['competition' => $this->listing($ref), 'ref' => $ref]);
    }

    public function verification(string $ref): JsonResponse
    {
        $this->listing($ref);
        try {
            return response()->json(['data' => Verity::verification($ref)])->header('Cache-Control', 'public, max-age=30');
        } catch (VerityException) {
            abort(404);
        }
    }

    public function live(string $ref): View
    {
        $competition = $this->listing($ref);

        return view('storefront.live-draw', ['competition' => $competition, 'ref' => $ref]);
    }

    /** Public: what the live draw page shows. Never the winners' owner references. */
    public function status(string $ref): JsonResponse
    {
        $this->listing($ref);
        $s = Verity::liveDrawStatus($ref);

        return response()->json([
            'status' => $s['status'],
            'seconds_to_round' => $s['seconds_to_round'],
            'beacon_round' => $s['beacon_round'],
            'drawn' => $s['drawn'],
            'winners' => array_map(fn ($w) => ['position' => $w['position'], 'ticket' => $w['ticket'], 'prize' => $w['prize']], $s['winners']),
        ])->header('Cache-Control', 'no-store');
    }

    private function listing(string $ref): Competition
    {
        return Competition::with('verity')->where('verity_ref', $ref)->whereNull('archived_at')->firstOrFail();
    }
}
