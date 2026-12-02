<?php

namespace App\Http\Controllers\Operator;

use App\Competitions\EnterPostalEntry;
use App\Http\Controllers\Controller;
use App\Models\Operator;
use App\Models\Tenant\Competition;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Adding free postal entries to a competition's draw from its page in the dashboard. */
class PostalEntryController extends Controller
{
    public function store(Request $request, Operator $operator, Competition $competition, EnterPostalEntry $enter): RedirectResponse
    {
        abort_unless($competition->isPublished(), 404);
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:60'],
            'last_name' => ['required', 'string', 'max:60'],
            'email' => ['nullable', 'email:rfc', 'max:255'],
            'postcode' => ['required', 'string', 'max:12'],
            'received_on' => ['required', 'date', 'before_or_equal:today'],
            'checked' => ['accepted'],
        ], ['checked.accepted' => 'Confirm the entry is complete and arrived before the competition closed.']);
        $entry = $enter($competition, $data, $request->user()->id);

        return back()->with('success', "Postal entry added for {$entry->name()}: ticket {$entry->ticket_number}.");
    }
}
