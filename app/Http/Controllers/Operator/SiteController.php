<?php

namespace App\Http\Controllers\Operator;

use App\Http\Controllers\Controller;
use App\Models\Operator;
use App\Operators\Dashboard;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class SiteController extends Controller
{
    public function show(Request $request, Operator $operator): Response
    {
        return Inertia::render('operator/overview', [
            'dashboard' => (new Dashboard($operator))->toArray(),
            'firstName' => Str::before((string) $request->user()->name, ' '),
            'siteUrl' => rtrim($operator->url(), '/'),
            'testMode' => $operator->payment_provider === 'test',
            'isLive' => $operator->status === 'live',
        ]);
    }
}
