<?php

namespace App\Customers;

use App\Mail\AccountMoved;
use App\Models\Tenant\Customer;
use App\Models\Tenant\CustomerImport;
use App\Storefront\Mailer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Moves customers across from another platform (RaffleX, CompEngine, WooCommerce or any CSV): names, emails,
 * phone numbers, dates of birth, marketing consent and wallet balances.
 *
 * - The operator uploads the export; headers() suggests which column is which, and they confirm.
 * - Customers already on the site (same email) are left alone, so running an import twice never doubles a balance.
 * - Balances become site credit, recorded in the wallet ledger as "Balance moved from your old site".
 * - Marketing consent only comes across when the file says so; nobody is opted in by default.
 * - Nobody under 18 is imported. Anyone without a date of birth is asked for it before their first entry.
 * - Passwords never come across: optionally, everyone is emailed a link to set one (valid 14 days).
 */
class ImportCustomers
{
    public const FIELDS = [
        'email' => 'Email',
        'first_name' => 'First name',
        'last_name' => 'Last name',
        'full_name' => 'Full name',
        'phone' => 'Phone',
        'date_of_birth' => 'Date of birth',
        'balance' => 'Wallet balance (£)',
        'marketing' => 'Marketing consent',
        'joined' => 'Date joined',
    ];

    public const SOURCES = ['rafflex' => 'RaffleX', 'compengine' => 'CompEngine', 'woocommerce' => 'WordPress / WooCommerce', 'other' => 'Another platform'];

    /** Header names other platforms use, lowercased with spaces/underscores/dashes removed. */
    private const SYNONYMS = [
        'email' => ['email', 'emailaddress', 'useremail', 'customeremail', 'billingemail', 'mail'],
        'first_name' => ['firstname', 'billingfirstname', 'forename', 'givenname', 'first'],
        'last_name' => ['lastname', 'surname', 'billinglastname', 'familyname', 'last'],
        'full_name' => ['name', 'fullname', 'displayname', 'customername', 'username'],
        'phone' => ['phone', 'mobile', 'telephone', 'billingphone', 'phonenumber', 'mobilenumber', 'tel'],
        'date_of_birth' => ['dob', 'dateofbirth', 'birthday', 'birthdate', 'dateofbirthddmmyyyy'],
        'balance' => ['balance', 'wallet', 'walletbalance', 'credit', 'sitecredit', 'accountcredit', 'cashbalance', 'creditbalance', 'accountbalance', 'walletamount'],
        'marketing' => ['marketing', 'newsletter', 'optin', 'marketingconsent', 'subscribed', 'acceptsmarketing', 'emailmarketing', 'marketingoptin', 'emailoptin'],
        'joined' => ['registered', 'created', 'dateregistered', 'userregistered', 'createdat', 'joined', 'signupdate', 'datecreated', 'registrationdate'],
    ];

    public function __construct(private Wallet $wallet, private Mailer $mailer, private WelcomeLink $links) {}

    /** @return array{headers: list<string>, sample: list<list<string>>, mapping: array<string, ?int>, rows: int} */
    public function preview(string $path): array
    {
        $rows = $this->rows($path);
        $headers = array_map(fn ($h) => trim((string) $h), $rows->current() ?? []);
        $sample = [];
        $count = 0;
        $rows->next();
        while ($rows->valid()) {
            if ($count < 5) {
                $sample[] = array_map('strval', $rows->current());
            }
            $count++;
            $rows->next();
        }

        return ['headers' => $headers, 'sample' => $sample, 'mapping' => $this->suggest($headers), 'rows' => $count];
    }

    /** @param list<string> $headers @return array<string, ?int> field => column index */
    public function suggest(array $headers): array
    {
        $normal = array_map(fn ($h) => preg_replace('/[^a-z0-9]/', '', strtolower($h)), $headers);
        $mapping = [];
        foreach (self::SYNONYMS as $field => $names) {
            $index = null;
            foreach ($names as $name) {
                $found = array_search($name, $normal, true);
                if ($found !== false && ! in_array($found, $mapping, true)) {
                    $index = $found;
                    break;
                }
            }
            $mapping[$field] = $index;
        }
        if ($mapping['first_name'] !== null || $mapping['last_name'] !== null) {
            $mapping['full_name'] = null;
        }

        return $mapping;
    }

    public function run(CustomerImport $import): void
    {
        $import->forceFill(['status' => 'importing'])->save();
        $map = $import->mapping ?? [];
        $problems = [];
        $created = 0;
        $skipped = 0;
        $credit = 0;
        $total = 0;
        $invites = [];

        try {
            $rows = $this->rows(Storage::disk('local')->path($import->file_path));
            $rows->next(); // headers
            $line = 1;
            while ($rows->valid()) {
                $row = $rows->current();
                $rows->next();
                $line++;
                $total++;
                $get = fn (string $field) => isset($map[$field]) && $map[$field] !== null ? trim((string) ($row[(int) $map[$field]] ?? '')) : '';

                $email = Str::lower($get('email'));
                if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $skipped++;
                    $this->note($problems, "Row {$line}: no valid email, skipped.");

                    continue;
                }
                if (Customer::where('email', $email)->exists()) {
                    $skipped++;

                    continue;
                }
                [$first, $last] = $this->names($get('first_name'), $get('last_name'), $get('full_name'), $email);
                $dob = $this->date($get('date_of_birth'));
                if ($dob !== null && $dob->gt(CarbonImmutable::now()->subYears(18))) {
                    $skipped++;
                    $this->note($problems, "Row {$line}: {$email} is under 18, not imported.");

                    continue;
                }
                $balance = $this->pence($get('balance'));
                if ($balance === null && $get('balance') !== '') {
                    $this->note($problems, "Row {$line}: couldn’t read the balance “{$get('balance')}” for {$email}; imported with no balance.");
                }

                $customer = Customer::create([
                    'first_name' => Str::limit($first, 60, ''),
                    'last_name' => Str::limit($last, 60, ''),
                    'email' => $email,
                    'password' => Str::random(48),
                    'phone' => Str::limit($get('phone'), 30, '') ?: null,
                    'date_of_birth' => $dob?->toDateString(),
                    'marketing_opt_in' => $this->yes($get('marketing')),
                    'imported_from' => $import->source,
                    'imported_at' => now(),
                ]);
                if (($joined = $this->date($get('joined'))) !== null) {
                    $customer->forceFill(['created_at' => $joined])->saveQuietly();
                }
                if ($balance !== null && $balance > 0) {
                    $this->wallet->credit($customer, $balance, 'import', 'import:'.$import->id, 'Balance moved from your old site');
                    $credit += $balance;
                }
                $created++;
                if ($import->send_invites) {
                    $invites[] = $customer->id;
                }
                if ($created % 250 === 0) {
                    $import->forceFill(['created_count' => $created, 'skipped_count' => $skipped, 'credit_pence' => $credit, 'total_rows' => $total])->save();
                }
            }
        } catch (Throwable $e) {
            $import->forceFill(['status' => 'failed', 'problems' => array_merge($problems, ['The import stopped: '.$e->getMessage()]),
                'created_count' => $created, 'skipped_count' => $skipped, 'credit_pence' => $credit, 'total_rows' => $total])->save();
            report($e);

            return;
        }

        foreach (Customer::whereIn('id', $invites)->cursor() as $customer) {
            $this->mailer->send($customer->email, new AccountMoved($customer, $this->links->make($customer), $customer->credit_pence));
        }

        $import->forceFill(['status' => 'done', 'problems' => $problems, 'created_count' => $created, 'skipped_count' => $skipped,
            'credit_pence' => $credit, 'total_rows' => $total])->save();
        Storage::disk('local')->delete($import->file_path);
    }

    /** @return \Generator<int, list<string|null>> */
    private function rows(string $path): \Generator
    {
        $handle = fopen($path, 'rb');
        $first = (string) fgets($handle);
        $delimiter = collect([',', ';', "\t", '|'])->sortByDesc(fn ($d) => substr_count($first, $d))->first();
        rewind($handle);
        if (fread($handle, 3) !== "\xEF\xBB\xBF") {
            rewind($handle);
        }
        while (($row = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
            if ($row === [null] || $row === ['']) {
                continue;
            }
            yield array_map(fn ($v) => $v === null ? null : (mb_check_encoding($v, 'UTF-8') ? $v : mb_convert_encoding($v, 'UTF-8', 'Windows-1252')), $row);
        }
        fclose($handle);
    }

    /** @return array{0:string, 1:string} */
    private function names(string $first, string $last, string $full, string $email): array
    {
        if ($first === '' && $last === '' && $full !== '') {
            $parts = preg_split('/\s+/', $full) ?: [];
            $first = (string) array_shift($parts);
            $last = implode(' ', $parts);
        }
        if ($first === '') {
            $first = Str::title(Str::before($email, '@'));
        }

        return [$first, $last === '' ? '-' : $last];
    }

    private function date(string $value): ?CarbonImmutable
    {
        if ($value === '') {
            return null;
        }
        foreach (['Y-m-d', 'Y-m-d H:i:s', 'd/m/Y', 'd/m/Y H:i', 'd/m/Y H:i:s', 'j/n/Y', 'd-m-Y', 'j-n-Y', 'd.m.Y', 'j.n.Y', 'Y/m/d', 'd/m/y', 'j/n/y'] as $format) {
            try {
                $date = CarbonImmutable::createFromFormat('!'.$format, $value, 'Europe/London');
            } catch (Throwable) {
                continue;
            }
            if ($date !== false && $date !== null && $date->format($format) === $value) {
                return $date->year > 1900 && $date->isPast() ? $date : null;
            }
        }
        if (preg_match('#^\d{1,2}[/.-]\d{1,2}[/.-]\d{2,4}#', $value)) {
            return null; // day-first UK dates only: never guess "1/2/1990" the American way
        }
        try {
            $date = CarbonImmutable::parse($value, 'Europe/London');

            return $date->year > 1900 && $date->isPast() ? $date : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function pence(string $value): ?int
    {
        $clean = str_replace(['£', ',', ' ', 'GBP'], '', $value);
        if ($clean === '') {
            return 0;
        }

        return is_numeric($clean) && (float) $clean >= 0 ? (int) round(((float) $clean) * 100) : null;
    }

    private function yes(string $value): bool
    {
        return in_array(Str::lower(trim($value)), ['1', 'yes', 'y', 'true', 'subscribed', 'opted in', 'opt-in', 'optin', 'on'], true);
    }

    /** @param list<string> $problems */
    private function note(array &$problems, string $message): void
    {
        if (count($problems) < 200) {
            $problems[] = $message;
        }
    }
}
