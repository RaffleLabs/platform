<?php

namespace App\View;

use App\Storefront\Basket;
use App\Storefront\Theme;
use App\Tenancy\CurrentOperator;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** What every storefront view gets: the operator, its theme, the basket count and the signed-in customer. */
class StorefrontComposer
{
    public function __construct(private CurrentOperator $current, private Basket $basket) {}

    public function compose(View $view): void
    {
        $operator = $this->current->get();
        if ($operator === null) {
            return;
        }
        $view->with([
            'operator' => $operator,
            'theme' => Theme::for($operator),
            'basketCount' => $this->basket->count(),
            'customer' => Auth::guard('customer')->user(),
        ]);
    }
}
