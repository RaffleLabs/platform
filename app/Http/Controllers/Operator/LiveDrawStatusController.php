<?php

namespace App\Http\Controllers\Operator;

use App\Http\Controllers\Controller;
use App\Models\Operator;
use App\Models\Tenant\Competition;
use Illuminate\Http\JsonResponse;
use RaffleLabs\Verity\Facades\Verity;

/** Polled by the competition page during a live draw: countdown to the drand round, then the winners. */
class LiveDrawStatusController extends Controller
{
    public function __invoke(Operator $operator, Competition $competition): JsonResponse
    {
        abort_unless($competition->isPublished(), 404);

        return response()->json(Verity::liveDrawStatus($competition->verity_ref));
    }
}
