<?php

namespace App\Http\Controllers;

use App\Tenancy\CurrentOperator;
use Illuminate\View\View;

/** Operator storefronts. Server-rendered so search engines can read them; full design lands in phase 3. */
class StorefrontController extends Controller
{
    public function home(CurrentOperator $current): View
    {
        return view('storefront.home', ['operator' => $current->get()]);
    }
}
