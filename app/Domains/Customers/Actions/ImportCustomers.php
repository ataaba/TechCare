<?php

namespace App\Domains\Customers\Actions;

use App\Domains\Customers\Models\Customer;
use App\Domains\Customers\Support\PhoneNumber;
use App\Domains\Support\CsvImport;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;

/** Reprise du fichier client. Un numéro déjà connu est ignoré : la fiche existante fait foi. */
class ImportCustomers
{
    public const COLUMNS = ['type', 'nom', 'contact', 'telephone', 'email', 'adresse'];

    /** @return array{preview: bool, created: int, skipped: int, errors: list<array{line: int, message: string}>} */
    public function handle(UploadedFile $file, bool $preview): array
    {
        return CsvImport::run($file, ['nom', 'telephone', 'email'], function (array $row): bool {
            $data = [
                'type' => str_starts_with(mb_strtolower($row['type'] ?? ''), 'entreprise') ? 'company' : 'individual',
                'name' => $row['nom'],
                'contact_name' => ($row['contact'] ?? '') ?: $row['nom'],
                'phone' => $row['telephone'] === '' ? '' : PhoneNumber::normalize($row['telephone']),
                'email' => mb_strtolower($row['email']),
                'address' => ($row['adresse'] ?? '') ?: null,
            ];

            Validator::make($data, [
                'name' => ['required', 'max:255'],
                'contact_name' => ['required', 'max:255'],
                'phone' => ['required', 'regex:'.PhoneNumber::PATTERN],
                'email' => ['required', 'email', 'max:255'],
                'address' => ['nullable', 'max:255'],
            ], [], ['name' => 'nom', 'phone' => 'téléphone', 'email' => 'e-mail', 'address' => 'adresse'])->validate();

            return Customer::firstOrCreate(['phone' => $data['phone']], $data)->wasRecentlyCreated;
        }, $preview);
    }
}
