<?php

namespace App\Http\Controllers\Admin;

use App\Admin\PlatformDashboard;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OverviewController extends Controller
{
    public function __invoke(Request $request): Response
    {
        return Inertia::render('admin/overview', [
            'dashboard' => (new PlatformDashboard)->toArray(),
            'firstName' => strtok((string) $request->user()->name, ' '),
        ]);
    }
}
