<?php

namespace App\View;

use App\Marketing\MarketingContent;
use Illuminate\View\View;

class MarketingComposer
{
    public function __construct(private MarketingContent $content) {}

    public function compose(View $view): void
    {
        $view->with('content', $this->content);
    }
}
