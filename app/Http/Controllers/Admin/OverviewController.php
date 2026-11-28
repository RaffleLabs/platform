<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Operator;
use Inertia\Inertia;
use Inertia\Response;

class OverviewController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('admin/overview', [
            'counts' => [
                'operators' => Operator::count(),
                'live' => Operator::where('status', 'live')->count(),
                'onboarding' => Operator::where('status', 'onboarding')->count(),
                'monthly' => Operator::where('billing_model', 'monthly')->count(),
                'done_for_you' => Operator::where('billing_model', 'done_for_you')->count(),
            ],
            'recent' => Operator::latest()->limit(8)->get(['id', 'name', 'slug', 'status', 'created_at']),
        ]);
    }
}
