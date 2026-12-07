<?php

namespace App\Http\Controllers\Operator;

use App\Customers\ImportCustomers;
use App\Http\Controllers\Controller;
use App\Jobs\RunCustomerImport;
use App\Models\Operator;
use App\Models\Tenant\CustomerImport;
use App\Support\LocalTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Customers → Import: bring customers and balances across from RaffleX, CompEngine, WooCommerce or any CSV. */
class CustomerImportController extends Controller
{
    public function index(Operator $operator): Response
    {
        return Inertia::render('operator/customers/import', [
            'sources' => ImportCustomers::SOURCES,
            'imports' => CustomerImport::latest('id')->take(20)->get()->map(fn (CustomerImport $i) => self::row($i)),
            'current' => null,
        ]);
    }

    public function store(Request $request, Operator $operator, ImportCustomers $importer): RedirectResponse
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:51200'],
            'source' => ['required', Rule::in(array_keys(ImportCustomers::SOURCES))],
        ], ['file.mimes' => 'Upload a CSV file. In Excel or Numbers, use File → Save as / Export → CSV.']);
        $path = $request->file('file')->storeAs("imports/{$operator->id}", Str::random(32).'.csv', 'local');
        $preview = $importer->preview(storage_path('app/private/'.$path));
        if ($preview['headers'] === [] || $preview['rows'] === 0) {
            throw ValidationException::withMessages(['file' => 'That file has no customers in it.']);
        }
        $import = CustomerImport::create([
            'source' => $data['source'], 'file_path' => $path, 'file_name' => Str::limit($request->file('file')->getClientOriginalName(), 120, ''),
            'mapping' => $preview['mapping'], 'total_rows' => $preview['rows'], 'user_id' => $request->user()->id,
        ]);

        return to_route('operator.customers.import.show', [$operator, $import]);
    }

    public function show(Operator $operator, CustomerImport $import, ImportCustomers $importer): Response
    {
        $preview = $import->status === 'uploaded' ? $importer->preview(storage_path('app/private/'.$import->file_path)) : null;

        return Inertia::render('operator/customers/import', [
            'sources' => ImportCustomers::SOURCES,
            'imports' => CustomerImport::latest('id')->take(20)->get()->map(fn (CustomerImport $i) => self::row($i)),
            'current' => self::row($import) + [
                'fields' => ImportCustomers::FIELDS,
                'headers' => $preview['headers'] ?? [],
                'sample' => $preview['sample'] ?? [],
                'mapping' => $import->mapping,
                'problems' => $import->problems ?? [],
            ],
        ]);
    }

    public function run(Request $request, Operator $operator, CustomerImport $import): RedirectResponse
    {
        abort_unless($import->status === 'uploaded', 409);
        $data = $request->validate([
            'mapping' => ['array'],
            'mapping.*' => ['nullable', 'integer', 'min:0'],
            'send_invites' => ['boolean'],
        ]);
        $mapping = array_intersect_key($data['mapping'] ?? [], ImportCustomers::FIELDS);
        if (! isset($mapping['email'])) {
            throw ValidationException::withMessages(['mapping' => 'Choose which column holds the email address.']);
        }
        $import->forceFill(['mapping' => $mapping, 'send_invites' => (bool) ($data['send_invites'] ?? false), 'status' => 'importing'])->save();
        RunCustomerImport::dispatch($operator->id, $import->id);

        return to_route('operator.customers.import.show', [$operator, $import])->with('success', 'Importing now. This page updates as it goes.');
    }

    /** @return array<string, mixed> */
    private static function row(CustomerImport $i): array
    {
        return [
            'id' => $i->id, 'source' => ImportCustomers::SOURCES[$i->source] ?? $i->source, 'file_name' => $i->file_name, 'status' => $i->status,
            'total_rows' => $i->total_rows, 'created_count' => $i->created_count, 'skipped_count' => $i->skipped_count,
            'credit_pence' => $i->credit_pence, 'send_invites' => $i->send_invites, 'created_at' => LocalTime::iso($i->created_at),
        ];
    }
}
