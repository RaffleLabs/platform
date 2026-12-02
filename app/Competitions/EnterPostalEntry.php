<?php

namespace App\Competitions;

use App\Models\Tenant\Competition;
use App\Models\Tenant\Customer;
use App\Models\Tenant\PostalEntry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RaffleLabs\Verity\Engine\VerityException;
use RaffleLabs\Verity\Facades\Verity;

/**
 * Enters one free postal entry into a competition's draw, with exactly the same chance as a paid ticket
 * (prize draw code 2.4). Only through Verity::addPostalEntry, inside a transaction with our own record, so
 * either both exist or neither does. Verity refuses if the competition has closed or sold out, or the person
 * would go over the limit per person.
 */
class EnterPostalEntry
{
    /** @param array{first_name: string, last_name: string, email?: ?string, postcode: string, received_on: string} $data */
    public function __invoke(Competition $competition, array $data, ?int $userId = null): PostalEntry
    {
        $email = isset($data['email']) && $data['email'] !== '' ? Str::lower($data['email']) : null;
        $customer = $email ? Customer::where('email', $email)->first() : null;
        if ($customer?->entryBlock()) {
            throw ValidationException::withMessages(['email' => 'This person’s account can’t enter right now (on a break, closed or paused), so their postal entry can’t be added.']);
        }

        return DB::transaction(function () use ($competition, $data, $email, $customer, $userId) {
            $entry = PostalEntry::create([
                'competition_id' => $competition->id, 'customer_id' => $customer?->id,
                'first_name' => $data['first_name'], 'last_name' => $data['last_name'], 'email' => $email,
                'postcode' => Str::upper(trim($data['postcode'])), 'received_on' => $data['received_on'], 'user_id' => $userId,
            ]);
            $owner = $customer ? $customer->ownerRef() : 'postal:'.$entry->id;
            try {
                $group = Verity::addPostalEntry($competition->verity_ref, $owner, ['host_ref' => 'postal:'.$entry->id]);
            } catch (VerityException $e) {
                throw ValidationException::withMessages(['competition' => $e->getMessage()]);
            }
            $entry->update([
                'owner_ref' => $owner, 'entry_reference' => $group->reference,
                'ticket_number' => (int) $group->entries()->value('number'),
            ]);

            return $entry;
        });
    }
}
