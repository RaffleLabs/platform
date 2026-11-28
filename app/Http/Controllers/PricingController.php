<?php

namespace App\Http\Controllers;

use App\Pricing\Catalog;
use Illuminate\Http\JsonResponse;

/** Public price list, read by the marketing site's pricing page. */
class PricingController extends Controller
{
    public function __invoke(Catalog $catalog): JsonResponse
    {
        return response()->json($catalog->public())->header('Cache-Control', 'public, max-age=60');
    }
}
