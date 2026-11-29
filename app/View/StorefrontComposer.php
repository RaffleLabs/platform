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

    /** The site builder's live preview: ?preview_theme=<base64 JSON of visual settings>. */
    private function preview(): ?array
    {
        $raw = request()->query('preview_theme');
        if (! is_string($raw) || strlen($raw) > 2000) {
            return null;
        }
        $data = json_decode((string) base64_decode(strtr($raw, '-_', '+/'), true), true);

        return is_array($data) ? $data : null;
    }

    public function compose(View $view): void
    {
        $operator = $this->current->get();
        if ($operator === null) {
            return;
        }
        $view->with([
            'operator' => $operator,
            'theme' => Theme::for($operator, $this->preview()),
            'previewing' => $this->preview() !== null,
            'basketCount' => $this->basket->count(),
            'customer' => Auth::guard('customer')->user(),
        ]);
    }
}
