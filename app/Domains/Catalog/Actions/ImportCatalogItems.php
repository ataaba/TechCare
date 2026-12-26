<?php

namespace App\Domains\Catalog\Actions;

use App\Domains\Catalog\Models\CatalogItem;
use App\Domains\Catalog\Models\ServiceCategory;
use App\Domains\Catalog\Models\Tax;
use App\Domains\Support\CsvImport;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;

/**
 * Reprise du catalogue. Un article est reconnu par sa référence, à défaut par son nom.
 * Catégories et taxes doivent exister : une faute de frappe ne doit pas en créer de nouvelles.
 */
class ImportCatalogItems
{
    public const COLUMNS = ['type', 'nom', 'reference', 'prix', 'categorie', 'taxe'];

    private const TYPES = ['service' => 'service', 'piece' => 'part', 'pièce' => 'part', 'article' => 'part'];

    /** @return array{preview: bool, created: int, skipped: int, errors: list<array{line: int, message: string}>} */
    public function handle(UploadedFile $file, bool $preview): array
    {
        $byName = fn ($model) => $model::where('is_active', true)->get()
            ->mapWithKeys(fn ($m) => [mb_strtolower($m->getAttribute('name')) => $m->getKey()])->all();
        $categories = $byName(ServiceCategory::class);
        $taxes = $byName(Tax::class);

        return CsvImport::run($file, ['type', 'nom', 'prix'], function (array $row) use ($categories, $taxes): bool {
            $category = mb_strtolower($row['categorie'] ?? '');
            $tax = mb_strtolower($row['taxe'] ?? '');
            $data = [
                'type' => self::TYPES[mb_strtolower($row['type'])] ?? null,
                'name' => $row['nom'],
                'reference' => ($row['reference'] ?? '') ?: null,
                // « 25 000 » comme « 25000 » ; jamais de décimales en francs CFA.
                'unit_price' => preg_replace('/[\s\x{00A0}\x{202F}]+/u', '', $row['prix']),
                'category_id' => $category === '' ? null : ($categories[$category] ?? false),
                'tax_id' => $tax === '' ? null : ($taxes[$tax] ?? false),
                'is_active' => true,
            ];

            Validator::make($data, [
                'type' => ['required'],
                'name' => ['required', 'max:255'],
                'reference' => ['nullable', 'max:60'],
                'unit_price' => ['required', 'regex:/^\d{1,9}$/'],
                'category_id' => [fn ($a, $v, $fail) => $v === false ? $fail('Catégorie inconnue.') : null],
                'tax_id' => [fn ($a, $v, $fail) => $v === false ? $fail('Taxe inconnue.') : null],
            ], ['type.required' => 'Type attendu : service ou pièce.'], ['name' => 'nom', 'reference' => 'référence', 'unit_price' => 'prix'])->validate();

            $known = $data['reference'] !== null
                ? CatalogItem::where('reference', $data['reference'])
                : CatalogItem::whereRaw('lower(name) = ?', [mb_strtolower($data['name'])]);

            if ($known->exists()) {
                return false;
            }

            CatalogItem::create($data);

            return true;
        }, $preview);
    }
}
