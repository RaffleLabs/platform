<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Enquiry;
use App\Support\LocalTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Forms sent from rafflelabs.co.uk (each one is also emailed to platform.enquiries_to). */
class EnquiryController extends Controller
{
    public function index(Request $request): Response
    {
        $type = $request->query('type');
        $show = $request->query('show') === 'all' ? 'all' : 'open';

        $enquiries = Enquiry::query()
            ->when(is_string($type) && isset(Enquiry::TYPES[$type]), fn ($q) => $q->where('type', $type))
            ->when($show === 'open', fn ($q) => $q->whereNull('handled_at'))
            ->latest()
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Enquiry $e) => [
                'id' => $e->id,
                'type' => $e->type,
                'type_label' => Enquiry::TYPES[$e->type] ?? $e->type,
                'name' => trim($e->first_name.' '.$e->last_name),
                'email' => $e->email,
                'phone' => $e->phone,
                'company' => $e->company,
                'website' => $e->website,
                'volume' => $e->volume,
                'message' => $e->message,
                'page' => $e->page,
                'received' => LocalTime::human($e->created_at),
                'handled' => $e->handled_at !== null,
            ]);

        return Inertia::render('admin/enquiries', [
            'enquiries' => $enquiries,
            'types' => Enquiry::TYPES,
            'filters' => ['type' => isset(Enquiry::TYPES[(string) $type]) ? $type : null, 'show' => $show],
            'open' => Enquiry::whereNull('handled_at')->count(),
        ]);
    }

    public function update(Request $request, Enquiry $enquiry): RedirectResponse
    {
        $data = $request->validate(['handled' => ['required', 'boolean']]);
        $enquiry->forceFill(['handled_at' => $data['handled'] ? now() : null])->save();

        return back();
    }
}
