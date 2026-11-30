<?php

namespace App\Http\Controllers\Operator;

use App\Competitions\CompetitionPresenter;
use App\Http\Controllers\Controller;
use App\Models\Operator;
use App\Models\Tenant\Winner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class WinnerController extends Controller
{
    public function index(Request $request, Operator $operator): Response
    {
        $status = $request->string('claim_status')->toString();
        $winners = Winner::with('competition:id,title', 'customer:id,first_name,last_name,email')
            ->when(in_array($status, Winner::CLAIM_STATUSES, true), fn ($q) => $q->where('claim_status', $status))
            ->latest('won_at')->paginate(50)->withQueryString()
            ->through(fn (Winner $w) => CompetitionPresenter::winner($w) + ['competition' => $w->competition?->only('id', 'title')]);

        return Inertia::render('operator/winners', ['winners' => $winners, 'filters' => ['claim_status' => $status]]);
    }

    public function update(Request $request, Operator $operator, Winner $winner): RedirectResponse
    {
        $data = $request->validate([
            'claim_status' => ['required', Rule::in(['unclaimed', 'claimed', 'paid'])],
            'display_name' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        abort_if($winner->claim_status === 'forfeited', 422, 'A forfeited prize can’t be changed.');
        $winner->update($data);

        return back()->with('success', 'Winner updated.');
    }
}
