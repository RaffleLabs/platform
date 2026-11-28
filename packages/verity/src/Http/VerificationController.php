<?php

namespace RaffleLabs\Verity\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RaffleLabs\Verity\Models\Competition;
use RaffleLabs\Verity\VerityEngine;

/**
 * The package's optional public routes (VERITY_ROUTES=true): read-only JSON for the verifiers.
 */
class VerificationController
{
    public function verification(string $ref, VerityEngine $verity): JsonResponse
    {
        $c = Competition::query()->where('ref', $ref)->orWhere('slug', $ref)->first();
        abort_if(! $c || $c->status === 'draft', 404);

        return response()->json(['data' => $verity->verification($c)])->header('Cache-Control', 'public, max-age=15');
    }

    public function audit(Request $request, VerityEngine $verity): JsonResponse
    {
        $ref = $request->query('competition');
        $c = is_string($ref) && $ref !== '' ? Competition::query()->where('ref', $ref)->orWhere('slug', $ref)->first() : null;
        abort_if(is_string($ref) && $ref !== '' && (! $c || $c->status === 'draft'), 404);

        return response()->json(['data' => ['events' => $verity->auditEvents($c, (int) $request->query('limit', 200))]])->header('Cache-Control', 'public, max-age=15');
    }
}
