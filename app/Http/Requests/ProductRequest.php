<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        // only allow updates if the user is logged in
        return backpack_auth()->check();
    }

    /**
     * SKU and slug fill themselves when left blank; whatever is typed is kept.
     */
    protected function prepareForValidation(): void
    {
        $id = $this->route('id');
        $fill = [];

        $sku = trim((string) $this->input('sku', ''));
        $fill['sku'] = $sku !== '' ? $sku : ($id ? \App\Models\Product::withTrashed()->find($id)?->sku : null) ?? \App\Models\Product::nextSku();

        $slug = \Illuminate\Support\Str::slug((string) $this->input('slug', ''));
        if ($slug === '' && trim((string) $this->input('name', '')) !== '') {
            $slug = \App\Models\Product::uniqueSlug((string) $this->input('name'), $id ? (int) $id : null);
        }
        $fill['slug'] = $slug;

        // Rich text: keep only the safe tags. An editor left empty saves as nothing.
        if ($this->has('description')) {
            $fill['description'] = \App\Support\RichText::clean((string) $this->input('description')) ?: null;
        }

        // Detail rows: blanks dropped, so an untouched quick-add row doesn't save.
        // The form always sends details_shown, so removing every row clears them.
        if ($this->has('details') || $this->boolean('details_shown')) {
            $fill['details'] = \App\Models\Product::normalizeDetails($this->input('details')) ?: null;
        }

        $this->merge($fill);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        $id = $this->route('id');

        return [
            'sku' => ['required', 'string', 'max:255', Rule::unique('products', 'sku')->ignore($id)],
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', Rule::unique('products', 'slug')->ignore($id)],
            'description' => ['nullable', 'string'],
            'short_description' => ['nullable', 'string'],
            'details' => ['nullable', 'array', 'max:30'],
            'details.*.name' => ['required', 'string', 'max:60'],
            'details.*.value' => ['required', 'string', 'max:255'],
            'price' => ['required', 'numeric', 'min:0'],
            'compare_at_price' => ['nullable', 'numeric', 'gte:price'],
            'cost_price' => ['nullable', 'numeric', 'min:0'],
            'stock_quantity' => ['required', 'integer', 'min:0'],
            'condition' => ['required', Rule::in(array_keys(\App\Models\Product::CONDITIONS))],
            'status' => ['required', Rule::in(['draft', 'published', 'archived'])],
            'category_id' => ['required', 'exists:categories,id'],
            'brand_id' => ['nullable', 'exists:brands,id'],
            'new_photos' => ['nullable', 'array', 'max:10'],
            'new_photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'remove_photos' => ['nullable', 'array'],
            'remove_photos.*' => ['integer'],
            // An existing photo id, or "new:N" for the Nth photo uploaded now.
            'cover_photo' => ['nullable', 'regex:/^(new:)?\d+$/'],
            // Square frame for the cover's shop card: JSON {x, y, w, h} as fractions.
            'cover_crop' => ['nullable', 'json'],
            // Square frame per photo: JSON {"<photo id or new:N>": {x, y, w, h}}.
            'photo_crops' => ['nullable', 'json', 'max:20000'],
            'photo_order' => ['nullable', 'json', 'max:5000'],
        ];
    }

    /**
     * Get the validation attributes that apply to the request.
     *
     * @return array
     */
    public function attributes()
    {
        return [
            'price' => 'our price',
            'compare_at_price' => 'original retail price',
        ];
    }

    /**
     * Get the validation messages that apply to the request.
     *
     * @return array
     */
    public function messages()
    {
        return [
            'compare_at_price.gte' => 'The original retail price should be the same as or higher than our price.',
            'details.max' => 'Up to 30 details per product.',
            'new_photos.max' => 'You can add up to 10 photos at a time.',
            'new_photos.*.image' => 'Each photo must be an image file.',
            'new_photos.*.mimes' => 'Photos must be JPG, PNG or WebP. On iPhone: Settings → Camera → Formats → Most Compatible.',
            'new_photos.*.max' => 'Each photo must be 10 MB or smaller.',
        ];
    }
}
