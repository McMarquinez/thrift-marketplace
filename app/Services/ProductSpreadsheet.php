<?php

namespace App\Services;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Products in and out of a spreadsheet (CSV, which Excel and Google Sheets
 * open and save). Rows are matched on SKU: a known SKU updates that product,
 * a new one adds a product.
 *
 * Import is two steps: plan() reads the file and says what would change
 * (with every problem found), apply() does it, all or nothing.
 */
class ProductSpreadsheet
{
    public const MAX_ROWS = 2000;

    /**
     * Column heading => what it holds. The order is the export order.
     */
    public const COLUMNS = [
        'sku' => 'Unique code for the item. Matches existing products.',
        'name' => 'Product name.',
        'slug' => 'Web address part. Leave blank to make one from the name.',
        'category' => 'Category name. Must exist, unless you let the import create it.',
        'brand' => 'Brand name (optional).',
        'condition' => 'new, like_new, very_good, good or fair (the shop labels also work).',
        'status' => 'draft, published or archived.',
        'price' => 'Our price, what the buyer pays.',
        'retail_price' => 'Original retail price (optional), shown crossed out.',
        'cost_price' => 'What it cost us (optional, never shown to buyers).',
        'stock' => 'Units in stock.',
        'short_description' => 'One or two lines (optional).',
        'description' => 'Full description (optional). Basic HTML like <b> and <ul> is kept.',
        'details' => 'Item details (optional), like: Color: Red; Size: M',
    ];

    /**
     * Other headings people are likely to type, mapped to ours.
     */
    private const ALIASES = [
        'our_price' => 'price',
        'selling_price' => 'price',
        'compare_at_price' => 'retail_price',
        'original_retail_price' => 'retail_price',
        'original_price' => 'retail_price',
        'srp' => 'retail_price',
        'cost' => 'cost_price',
        'stock_quantity' => 'stock',
        'units_in_stock' => 'stock',
        'quantity' => 'stock',
        'qty' => 'stock',
    ];

    /**
     * Defaults for a new product when its cell is blank or the column is missing.
     */
    private const NEW_PRODUCT_DEFAULTS = [
        'condition' => 'good',
        'status' => Product::STATUS_DRAFT,
        'stock_quantity' => 1,
    ];

    // ------------------------------------------------------------------
    // Export
    // ------------------------------------------------------------------

    /**
     * Writes every product (not deleted ones) as CSV to the given stream.
     */
    public function export($out): void
    {
        // A byte-order mark so Excel reads accents and the peso sign correctly.
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, array_keys(self::COLUMNS));

        Product::query()->with(['category:id,name', 'brand:id,name'])->lazyById(500)->each(function (Product $product) use ($out): void {
            fputcsv($out, array_map(self::safeCell(...), [
                $product->sku,
                $product->name,
                $product->slug,
                $product->category?->name,
                $product->brand?->name,
                $product->condition,
                $product->status,
                self::plainNumber($product->price),
                self::plainNumber($product->compare_at_price),
                self::plainNumber($product->cost_price),
                (string) $product->stock_quantity,
                $product->short_description,
                $product->description,
                Product::detailsToText($product->details),
            ]));
        });
    }

    /**
     * An empty sheet with the headings and two example rows.
     */
    public function template($out): void
    {
        $category = Category::query()->orderBy('id')->value('name') ?? 'Beauty';

        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, array_keys(self::COLUMNS));
        fputcsv($out, ['TS-000101', 'Vitamin C serum 30ml', '', $category, '', 'new', 'draft', '350', '1290', '0', '1', 'Sealed, from a brand review box.', '', 'Volume: 30 ml']);
        fputcsv($out, ['TS-000102', 'Wireless earbuds', '', $category, '', 'like_new', 'draft', '899', '2499', '', '1', 'Opened for photos only.', 'Complete with case and cable.', 'Color: White; Includes: Case, Cable']);
    }

    // ------------------------------------------------------------------
    // Import
    // ------------------------------------------------------------------

    /**
     * Reads a CSV and works out what importing it would do. Changes nothing.
     *
     * @return array{
     *     rows: list<array{line: int, sku: string, name: string, action: string, changes: array<string, array{0: mixed, 1: mixed}>, errors: list<string>, attributes: array<string, mixed>, category: ?string, brand: ?string}>,
     *     errors: list<string>,
     *     newCategories: list<string>,
     *     newBrands: list<string>,
     *     counts: array{create: int, update: int, unchanged: int, error: int},
     *     ignoredColumns: list<string>,
     * }
     */
    public function plan(string $contents, bool $createMissing): array
    {
        $result = [
            'rows' => [],
            'errors' => [],
            'newCategories' => [],
            'newBrands' => [],
            'counts' => ['create' => 0, 'update' => 0, 'unchanged' => 0, 'error' => 0],
            'ignoredColumns' => [],
        ];

        [$header, $records] = $this->readCsv($contents);

        if ($header === []) {
            $result['errors'][] = 'The file is empty.';

            return $result;
        }

        $columns = [];
        foreach ($header as $index => $heading) {
            $key = self::normalizeHeading($heading);
            $key = self::ALIASES[$key] ?? $key;
            if (array_key_exists($key, self::COLUMNS) && ! in_array($key, $columns, true)) {
                $columns[$index] = $key;
            } elseif (trim($heading) !== '') {
                $result['ignoredColumns'][] = trim($heading);
            }
        }

        if (! in_array('sku', $columns, true)) {
            $result['errors'][] = 'The first row must be the column headings, with a "sku" column. Download the template to see the layout.';

            return $result;
        }

        if (count($records) > self::MAX_ROWS) {
            $result['errors'][] = 'The file has '.count($records).' rows. Import up to '.self::MAX_ROWS.' at a time.';

            return $result;
        }

        if ($records === []) {
            $result['errors'][] = 'The file has headings but no products under them.';

            return $result;
        }

        // Look everything up once.
        $skus = [];
        foreach ($records as [, $cells]) {
            $sku = trim((string) ($cells[array_search('sku', $columns, true)] ?? ''));
            if ($sku !== '') {
                $skus[] = $sku;
            }
        }
        $existing = Product::withTrashed()->with(['category:id,name', 'brand:id,name'])->whereIn('sku', array_unique($skus))->get()->keyBy(fn (Product $p) => mb_strtolower($p->sku));
        $categories = $this->lookup(Category::query()->get(['id', 'name', 'slug']));
        $brands = $this->lookup(Brand::query()->get(['id', 'name', 'slug']));

        $seenSkus = [];
        $seenSlugs = [];
        $newCategories = [];
        $newBrands = [];

        foreach ($records as [$line, $cells]) {
            $values = [];
            foreach ($columns as $index => $key) {
                $values[$key] = self::cleanCell((string) ($cells[$index] ?? ''));
            }

            $row = [
                'line' => $line,
                'sku' => $values['sku'],
                'name' => $values['name'] ?? '',
                'action' => 'create',
                'changes' => [],
                'errors' => [],
                'attributes' => [],
                'category' => null,
                'brand' => null,
            ];

            $sku = $values['sku'];
            $product = null;

            if ($sku === '') {
                $row['errors'][] = 'SKU is missing.';
            } elseif (mb_strlen($sku) > 255) {
                $row['errors'][] = 'SKU is longer than 255 characters.';
            } elseif (isset($seenSkus[mb_strtolower($sku)])) {
                $row['errors'][] = "SKU {$sku} is also on row {$seenSkus[mb_strtolower($sku)]}. Each SKU can appear once.";
            } else {
                $seenSkus[mb_strtolower($sku)] = $line;
                $product = $existing->get(mb_strtolower($sku));
                if ($product?->trashed()) {
                    $row['errors'][] = "SKU {$sku} belongs to a deleted product. Use a different SKU.";
                    $product = null;
                }
            }

            $isNew = $product === null;
            $row['action'] = $isNew ? 'create' : 'update';
            $row['name'] = $row['name'] !== '' ? $row['name'] : (string) $product?->name;

            // Blank cells keep what the product already has (new products get defaults).
            $given = array_filter($values, fn ($v) => $v !== '');
            $attributes = [];

            if (isset($given['name'])) {
                $attributes['name'] = $given['name'];
            }

            if (isset($given['short_description'])) {
                $attributes['short_description'] = $given['short_description'];
            }
            if (isset($given['description'])) {
                $attributes['description'] = \App\Support\RichText::clean($given['description']) ?: null;
            }

            // Kept as "Name: value; ..." text until apply(), so it compares and previews simply.
            if (isset($given['details'])) {
                $details = Product::detailsFromText($given['details']);
                if ($details === []) {
                    $row['errors'][] = "Details \"{$given['details']}\" should look like: Color: Red; Size: M";
                } else {
                    $attributes['details'] = Product::detailsToText($details);
                }
            }

            foreach (['price' => 'price', 'retail_price' => 'compare_at_price', 'cost_price' => 'cost_price'] as $column => $field) {
                if (! isset($given[$column])) {
                    continue;
                }
                $number = self::parseNumber($given[$column]);
                if ($number === null || $number < 0) {
                    $row['errors'][] = Str::headline($column)." \"{$given[$column]}\" isn't a valid amount.";
                } else {
                    $attributes[$field] = number_format($number, 2, '.', '');
                }
            }

            if (isset($given['stock'])) {
                $stock = self::parseNumber($given['stock']);
                if ($stock === null || $stock < 0 || floor($stock) != $stock) {
                    $row['errors'][] = "Stock \"{$given['stock']}\" must be a whole number, 0 or more.";
                } else {
                    $attributes['stock_quantity'] = (int) $stock;
                }
            }

            if (isset($given['condition'])) {
                $condition = self::parseCondition($given['condition']);
                if ($condition === null) {
                    $row['errors'][] = "Condition \"{$given['condition']}\" isn't one of: ".implode(', ', array_keys(Product::CONDITIONS)).'.';
                } else {
                    $attributes['condition'] = $condition;
                }
            }

            if (isset($given['status'])) {
                $status = mb_strtolower($given['status']);
                if (! in_array($status, [Product::STATUS_DRAFT, Product::STATUS_PUBLISHED, Product::STATUS_ARCHIVED], true)) {
                    $row['errors'][] = "Status \"{$given['status']}\" must be draft, published or archived.";
                } else {
                    $attributes['status'] = $status;
                }
            }

            if (isset($given['category'])) {
                $category = $categories[mb_strtolower($given['category'])] ?? null;
                if ($category) {
                    $attributes['category_id'] = $category->id;
                } elseif ($createMissing) {
                    $newCategories[mb_strtolower($given['category'])] ??= $given['category'];
                    $row['category'] = $newCategories[mb_strtolower($given['category'])];
                } else {
                    $row['errors'][] = "Category \"{$given['category']}\" doesn't exist yet. Add it under Categories, or tick \"Create missing categories and brands\".";
                }
            }

            if (isset($given['brand'])) {
                $brand = $brands[mb_strtolower($given['brand'])] ?? null;
                if ($brand) {
                    $attributes['brand_id'] = $brand->id;
                } elseif ($createMissing) {
                    $newBrands[mb_strtolower($given['brand'])] ??= $given['brand'];
                    $row['brand'] = $newBrands[mb_strtolower($given['brand'])];
                } else {
                    $row['errors'][] = "Brand \"{$given['brand']}\" doesn't exist yet. Add it under Brands, or tick \"Create missing categories and brands\".";
                }
            }

            if ($isNew) {
                $attributes += self::NEW_PRODUCT_DEFAULTS;
                foreach (['name' => 'Name', 'price' => 'Price'] as $field => $label) {
                    if (! isset($attributes[$field]) && ! array_filter($row['errors'], fn ($e) => str_starts_with($e, $label))) {
                        $row['errors'][] = "{$label} is needed for a new product.";
                    }
                }
                if (! isset($attributes['category_id']) && $row['category'] === null && ! isset($given['category'])) {
                    $row['errors'][] = 'Category is needed for a new product.';
                }
            }

            if (isset($attributes['name']) && mb_strlen($attributes['name']) > 255) {
                $row['errors'][] = 'Name is longer than 255 characters.';
            }

            // Retail price can't be below our price (same rule as the product form).
            $price = $attributes['price'] ?? $product?->price;
            $retail = array_key_exists('compare_at_price', $attributes) ? $attributes['compare_at_price'] : $product?->compare_at_price;
            if ($price !== null && $retail !== null && (float) $retail < (float) $price) {
                $row['errors'][] = 'Retail price should be the same as or higher than our price.';
            }

            // Slug: given, kept, or made from the name. Always unique.
            if (isset($given['slug'])) {
                $slug = Str::slug($given['slug']);
                if ($slug === '') {
                    $row['errors'][] = "Slug \"{$given['slug']}\" has no letters or numbers.";
                } elseif (isset($seenSlugs[$slug]) || Product::withTrashed()->where('slug', $slug)->when($product, fn ($q) => $q->whereKeyNot($product->id))->exists()) {
                    $row['errors'][] = "Slug \"{$slug}\" is already used by another product.";
                } else {
                    $attributes['slug'] = $slug;
                }
            } elseif ($isNew && isset($attributes['name'])) {
                $attributes['slug'] = $this->uniqueSlug($attributes['name'], $seenSlugs);
            }
            if (isset($attributes['slug'])) {
                $seenSlugs[$attributes['slug']] = true;
            }

            if ($isNew) {
                $attributes['sku'] = $sku;
            } else {
                // Only what actually differs.
                foreach ($attributes as $field => $value) {
                    $old = $field === 'details'
                        ? Product::detailsToText($product->details)
                        : $product->getAttributes()[$field] ?? null;
                    $same = in_array($field, ['price', 'compare_at_price', 'cost_price'], true)
                        ? ($old !== null && (float) $old === (float) $value)
                        : (string) $old === (string) $value;
                    if ($same) {
                        unset($attributes[$field]);
                    }
                }
            }

            $row['attributes'] = $attributes;
            $row['changes'] = $this->describeChanges($product, $attributes, $row, $categories, $brands);

            if ($row['errors'] !== []) {
                $row['action'] = 'error';
            } elseif (! $isNew && $row['changes'] === []) {
                $row['action'] = 'unchanged';
            }

            $result['counts'][$row['action']]++;
            $result['rows'][] = $row;
        }

        $result['newCategories'] = array_values($newCategories);
        $result['newBrands'] = array_values($newBrands);

        return $result;
    }

    /**
     * Imports the file: everything, or nothing if any row has a problem.
     *
     * @return array{created: int, updated: int, unchanged: int, newCategories: int, newBrands: int}|array{errors: list<string>}
     */
    public function apply(string $contents, bool $createMissing): array
    {
        return DB::transaction(function () use ($contents, $createMissing): array {
            // Plan again inside the transaction: the shop may have changed since the preview.
            $plan = $this->plan($contents, $createMissing);

            if ($plan['errors'] !== [] || $plan['counts']['error'] > 0) {
                return ['errors' => $plan['errors'] ?: ['Some rows have problems. Fix them in the spreadsheet and upload it again.']];
            }

            $categoryIds = [];
            foreach ($plan['newCategories'] as $name) {
                $categoryIds[mb_strtolower($name)] = Category::query()->create([
                    'name' => $name,
                    'slug' => $this->uniqueSlugFor(Category::class, $name),
                    'is_active' => true,
                ])->id;
            }

            $brandIds = [];
            foreach ($plan['newBrands'] as $name) {
                $brandIds[mb_strtolower($name)] = Brand::query()->create([
                    'name' => $name,
                    'slug' => $this->uniqueSlugFor(Brand::class, $name),
                    'is_active' => true,
                ])->id;
            }

            $created = 0;
            $updated = 0;

            foreach ($plan['rows'] as $row) {
                if ($row['action'] === 'unchanged') {
                    continue;
                }

                $attributes = $row['attributes'];
                if (isset($attributes['details'])) {
                    $attributes['details'] = Product::detailsFromText($attributes['details']);
                }
                if ($row['category'] !== null) {
                    $attributes['category_id'] = $categoryIds[mb_strtolower($row['category'])];
                }
                if ($row['brand'] !== null) {
                    $attributes['brand_id'] = $brandIds[mb_strtolower($row['brand'])];
                }

                if ($row['action'] === 'create') {
                    Product::query()->create($attributes);
                    $created++;
                } else {
                    Product::query()->where('sku', $row['sku'])->firstOrFail()->update($attributes);
                    $updated++;
                }
            }

            return [
                'created' => $created,
                'updated' => $updated,
                'unchanged' => $plan['counts']['unchanged'],
                'newCategories' => count($categoryIds),
                'newBrands' => count($brandIds),
            ];
        });
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /**
     * @return array{0: list<string>, 1: list<array{0: int, 1: list<string>}>} header, and [line number, cells] per non-blank row
     */
    private function readCsv(string $contents): array
    {
        // Strip a byte-order mark, and fix files Excel saved in the Windows encoding.
        $contents = preg_replace('/^\xEF\xBB\xBF/', '', $contents);
        if (! mb_check_encoding($contents, 'UTF-8')) {
            $contents = mb_convert_encoding($contents, 'UTF-8', 'Windows-1252');
        }

        // Excel in some regions saves with semicolons; Google Sheets can save tabs.
        $firstLine = strtok($contents, "\r\n") ?: '';
        $delimiter = collect([',', ';', "\t"])->sortByDesc(fn ($d) => substr_count($firstLine, $d))->first();

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $contents);
        rewind($stream);

        $header = [];
        $records = [];
        $line = 0;
        while (($cells = fgetcsv($stream, null, $delimiter, '"', '')) !== false) {
            $line++;
            if ($cells === [null] || implode('', array_map('trim', array_map('strval', $cells))) === '') {
                continue;
            }
            if ($header === []) {
                $header = array_map('strval', $cells);

                continue;
            }
            $records[] = [$line, array_map('strval', $cells)];
        }
        fclose($stream);

        return [$header, $records];
    }

    /**
     * @return array<string, \Illuminate\Database\Eloquent\Model> keyed by lowercase name and slug
     */
    private function lookup(Collection $models): array
    {
        $map = [];
        foreach ($models as $model) {
            $map[mb_strtolower((string) $model->slug)] ??= $model;
        }
        foreach ($models as $model) {
            $map[mb_strtolower($model->name)] = $model;
        }

        return $map;
    }

    /**
     * Field => [before, after] in words, for the preview.
     */
    private function describeChanges(?Product $product, array $attributes, array $row, array $categories, array $brands): array
    {
        $names = fn (array $map, $id) => collect($map)->first(fn ($m) => $m->id === $id)?->name;
        $changes = [];

        foreach ($attributes as $field => $value) {
            if ($product === null && in_array($field, ['sku'], true)) {
                continue;
            }
            $label = match ($field) {
                'compare_at_price' => 'retail_price',
                'stock_quantity' => 'stock',
                'category_id' => 'category',
                'brand_id' => 'brand',
                default => $field,
            };
            $before = match ($field) {
                'category_id' => $product?->category?->name,
                'brand_id' => $product?->brand?->name,
                'details' => $product ? (Product::detailsToText($product->details) ?: null) : null,
                default => $product?->getAttributes()[$field] ?? null,
            };
            $after = match ($field) {
                'category_id' => $names($categories, $value),
                'brand_id' => $names($brands, $value),
                default => $value,
            };
            $changes[$label] = [$before, $after];
        }

        if ($row['category'] !== null) {
            $changes['category'] = [$product?->category?->name, $row['category'].' (new)'];
        }
        if ($row['brand'] !== null) {
            $changes['brand'] = [$product?->brand?->name, $row['brand'].' (new)'];
        }

        return $changes;
    }

    private function uniqueSlug(string $name, array $taken): string
    {
        $base = Str::slug($name) ?: 'product';
        $slug = $base;
        $n = 2;
        while (isset($taken[$slug]) || Product::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$n++;
        }

        return $slug;
    }

    private function uniqueSlugFor(string $model, string $name): string
    {
        $base = Str::slug($name) ?: 'item';
        $slug = $base;
        $n = 2;
        while ($model::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$n++;
        }

        return $slug;
    }

    private static function normalizeHeading(string $heading): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', '_', mb_strtolower(trim($heading))), '_');
    }

    private static function cleanCell(string $value): string
    {
        $value = trim($value);

        // Undo the apostrophe our export adds in front of formula-like text.
        return preg_match("/^'[=+\-@]/", $value) ? substr($value, 1) : $value;
    }

    /**
     * "1,299.00", "PHP 1299", "₱1,299" => 1299.0. Null if it isn't a number.
     */
    private static function parseNumber(string $value): ?float
    {
        $clean = preg_replace('/^(php|₱|p)\s*/iu', '', trim($value));
        $clean = str_replace([',', ' '], '', $clean);

        return is_numeric($clean) ? (float) $clean : null;
    }

    /**
     * The stored key ("like_new") or the shop label ("Opened, never used"),
     * ignoring case, spaces and punctuation.
     */
    private static function parseCondition(string $value): ?string
    {
        $squash = fn (string $text) => preg_replace('/[^a-z0-9]+/', '', mb_strtolower($text));
        $given = $squash($value);

        foreach (Product::CONDITIONS as $key => $label) {
            if ($given === $squash($key) || $given === $squash($label)) {
                return $key;
            }
        }

        return null;
    }

    private static function plainNumber($value): string
    {
        return $value === null ? '' : number_format((float) $value, 2, '.', '');
    }

    /**
     * Stop spreadsheet apps from running text that starts like a formula.
     */
    private static function safeCell(?string $value): string
    {
        $value = (string) $value;

        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }
}
