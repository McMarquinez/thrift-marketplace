<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\ProductRequest;
use App\Services\ProductPhotoService;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;

/**
 * Class ProductCrudController
 * @package App\Http\Controllers\Admin
 * @property-read \Backpack\CRUD\app\Library\CrudPanel\CrudPanel $crud
 */
class ProductCrudController extends CrudController
{
    use \Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\CreateOperation { store as traitStore; }
    use \Backpack\CRUD\app\Http\Controllers\Operations\UpdateOperation { update as traitUpdate; }
    use \Backpack\CRUD\app\Http\Controllers\Operations\DeleteOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\ShowOperation;

    /**
     * Configure the CrudPanel object. Apply settings to all operations.
     * 
     * @return void
     */
    public function setup()
    {
        CRUD::setModel(\App\Models\Product::class);
        CRUD::setRoute(config('backpack.base.route_prefix') . '/product');
        CRUD::setEntityNameStrings('product', 'products');
    }

    /**
     * Define what happens when the List operation is loaded.
     * 
     * @see  https://backpackforlaravel.com/docs/crud-operation-list-entries
     * @return void
     */
    protected function setupListOperation()
    {
        CRUD::addClause('withReservedQuantity');
        CRUD::addClause('with', 'images');
        CRUD::addButtonFromModelFunction('line', 'view_in_shop', 'shopLinkButton', 'beginning');
        CRUD::addButtonFromView('top', 'product_import_export', 'product_import_export', 'end');

        CRUD::addColumn([
            'name' => 'photo',
            'label' => 'Photo',
            'type' => 'closure',
            'escaped' => false,
            'function' => function ($entry) {
                $url = $entry->coverImageUrl();

                return $url
                    ? '<img src="'.e($url).'" alt="" class="admin-thumb" loading="lazy">'
                    : '<span class="admin-thumb admin-thumb-empty" title="No photo yet"><i class="la la-camera"></i></span>';
            },
        ]);
        CRUD::column('sku');
        CRUD::column('name');
        CRUD::addColumn([
            'name' => 'category_id',
            'label' => 'Category',
            'type' => 'select',
            'entity' => 'category',
            'model' => \App\Models\Category::class,
            'attribute' => 'name',
        ]);
        CRUD::addColumn([
            'name' => 'brand_id',
            'label' => 'Brand',
            'type' => 'select',
            'entity' => 'brand',
            'model' => \App\Models\Brand::class,
            'attribute' => 'name',
        ]);
        CRUD::column('compare_at_price')->type('number')->label('Retail price')->prefix('PHP ')->decimals(2);
        CRUD::column('price')->type('number')->label('Our price')->prefix('PHP ')->decimals(2);
        CRUD::addColumn([
            'name' => 'savings_percent',
            'label' => 'Savings',
            'type' => 'model_function',
            'function_name' => 'savingsPercent',
            'suffix' => '%',
        ]);
        CRUD::column('stock_quantity')->type('number')->label('Stock');
        CRUD::addColumn([
            'name' => 'reserved_quantity',
            'label' => 'Reserved',
            'type' => 'model_function',
            'function_name' => 'getReservedQuantityForAdmin',
        ]);
        CRUD::addColumn([
            'name' => 'available_quantity',
            'label' => 'Available',
            'type' => 'model_function',
            'function_name' => 'getAvailableQuantityForAdmin',
        ]);
        CRUD::column('condition');
        CRUD::column('status');
    }

    /**
     * Define what happens when the Create operation is loaded.
     * 
     * @see https://backpackforlaravel.com/docs/crud-operation-create
     * @return void
     */
    protected function setupCreateOperation()
    {
        CRUD::setValidation(ProductRequest::class);

        // Ctrl+Enter / Cmd+Enter saves (adds no input of its own).
        CRUD::addField(['name' => 'save_shortcut', 'type' => 'save_shortcut', 'wrapper' => ['class' => 'd-none']]);

        CRUD::field('sku')->label('SKU')
            ->default($this->crud->getCurrentOperation() === 'create' ? \App\Models\Product::nextSku() : null)
            ->hint('Filled in with the next free code. Change it if you like; leave it blank to get one automatically.');
        CRUD::field('name');
        CRUD::addField([
            'name' => 'slug',
            'type' => 'auto_slug',
            'source' => 'name',
            'hint' => 'Made from the name as you type. Edit it to set your own; clear it to go back to automatic.',
        ]);
        CRUD::addField([
            'name' => 'product_photos',
            'label' => 'Photos',
            'type' => 'product_photos',
            'upload' => true,
            'hint' => 'The cover photo is what buyers see in the shop. Clear, well-lit photos sell faster.',
        ]);
        CRUD::field('short_description')->type('textarea')
            ->hint('One or two lines for link previews when the item is shared.');
        CRUD::addField([
            'name' => 'description',
            'type' => 'rich_text',
            'placeholder' => 'What is it, what is included, any flaws worth knowing…',
            'hint' => 'Use bold, headings and lists to make it easy to scan. Pasted text keeps its basic formatting.',
        ]);
        CRUD::addField([
            'name' => 'details',
            'label' => 'Details',
            'type' => 'product_details',
            'suggestions' => $this->detailSuggestions(),
            'hint' => 'Color, size, shade and the like. Shown as tags under the price in the shop.',
        ]);
        CRUD::field('compare_at_price')->type('number')->label('Original retail price')
            ->prefix('PHP')
            ->attributes(['step' => '0.01', 'min' => 0])
            ->hint('What this costs in stores or online. Shown crossed out so buyers see how much they save.')
            ->wrapper(['class' => 'form-group col-md-6']);
        CRUD::field('price')->type('number')->label('Our price (selling price)')
            ->prefix('PHP')
            ->attributes(['step' => '0.01', 'min' => 0])
            ->hint('What the buyer pays. Promotions and discounts will be applied on top of this later.')
            ->wrapper(['class' => 'form-group col-md-6']);
        CRUD::field('cost_price')->type('number')->label('Cost (internal, optional)')
            ->prefix('PHP')
            ->attributes(['step' => '0.01', 'min' => 0])
            ->hint('Never shown to buyers. Free samples can be left at 0.');
        CRUD::field('stock_quantity')->type('number')->label('Units in stock')->attributes(['step' => 1, 'min' => 0]);
        CRUD::field('condition')->type('select_from_array')->options(\App\Models\Product::CONDITIONS)
            ->hint('Be honest here — it is what builds trust with neighbors.');
        CRUD::field('status')->type('select_from_array')->options([
            'draft' => 'draft',
            'published' => 'published',
            'archived' => 'archived',
        ]);
        CRUD::addField([
            'name' => 'category_id',
            'label' => 'Category',
            'type' => 'select',
            'entity' => 'category',
            'model' => \App\Models\Category::class,
            'attribute' => 'name',
        ]);
        CRUD::addField([
            'name' => 'brand_id',
            'label' => 'Brand',
            'type' => 'select',
            'entity' => 'brand',
            'model' => \App\Models\Brand::class,
            'attribute' => 'name',
        ]);

        $creating = $this->crud->getCurrentOperation() === 'create';
        CRUD::addField([
            'name' => 'shop_position',
            'label' => 'Place in the shop',
            'type' => 'select_from_array',
            'options' => $creating
                ? ['top' => 'At the top', 'bottom' => 'At the bottom']
                : ['' => 'Keep where it is', 'top' => 'Move to the top', 'bottom' => 'Move to the bottom'],
            'allows_null' => false,
            'default' => $creating ? 'top' : '',
            'hint' => 'Where it shows under Featured in the shop. To fine-tune the order, use <a href="'.e(route('admin.product.arrange')).'">Arrange order</a>.',
        ]);
    }

    /**
     * Define what happens when the Update operation is loaded.
     * 
     * @see https://backpackforlaravel.com/docs/crud-operation-update
     * @return void
     */
    protected function setupUpdateOperation()
    {
        $this->setupCreateOperation();
    }

    /**
     * Quick-add names and values: the presets first, then what other products
     * already use (most used first), so the shop's own words come up next time.
     *
     * @return array<string, list<string>>
     */
    private function detailSuggestions(): array
    {
        $used = [];
        \App\Models\Product::withTrashed()->whereNotNull('details')->pluck('details')
            ->each(function ($details) use (&$used): void {
                foreach (\App\Models\Product::normalizeDetails($details) as $detail) {
                    $used[$detail['name']][$detail['value']] = ($used[$detail['name']][$detail['value']] ?? 0) + 1;
                }
            });

        $suggestions = [];
        $lookup = [];
        foreach (\App\Models\Product::DETAIL_PRESETS as $name => $values) {
            $suggestions[$name] = $values;
            $lookup[mb_strtolower($name)] = $name;
        }

        // Custom names used on at least two products become chips too.
        uksort($used, fn ($a, $b) => array_sum($used[$b]) <=> array_sum($used[$a]));
        foreach ($used as $name => $counts) {
            $key = $lookup[mb_strtolower($name)] ?? null;
            if ($key === null) {
                if (array_sum($counts) < 2 || count($suggestions) >= 20) {
                    continue;
                }
                $key = $lookup[mb_strtolower($name)] = $name;
                $suggestions[$key] = [];
            }
            arsort($counts);
            $known = array_map('mb_strtolower', $suggestions[$key]);
            foreach (array_keys($counts) as $value) {
                if (! in_array(mb_strtolower((string) $value), $known, true)) {
                    $suggestions[$key][] = (string) $value;
                    $known[] = mb_strtolower((string) $value);
                }
            }
            $suggestions[$key] = array_slice($suggestions[$key], 0, 24);
        }

        return $suggestions;
    }

    public function store()
    {
        // Ctrl+Shift+Enter: save and open a blank form, just this once. Backpack
        // remembers the last save action as the Save button's default; keep
        // whatever it was, and skip its "save action changed" notice.
        $request = $this->crud->getRequest();
        $once = $request->input('_save_shortcut') === 'new';
        $remembered = session('create.saveAction');
        if ($once) {
            $request->merge(['_save_action' => 'save_and_new']);
            CRUD::setOperationSetting('showSaveActionChange', false);
        }

        $response = $this->traitStore();
        $this->syncPhotos();
        $this->applyShopPosition();

        if ($once) {
            $remembered === null ? session()->forget('create.saveAction') : session(['create.saveAction' => $remembered]);
        }

        return $response;
    }

    public function update()
    {
        $response = $this->traitUpdate();
        $this->syncPhotos();
        $this->applyShopPosition();

        return $response;
    }

    /**
     * "Place in the shop": top or bottom of the Featured order.
     */
    private function applyShopPosition(): void
    {
        $product = $this->crud->entry;
        $where = (string) $this->crud->getRequest()->input('shop_position', '');
        if (! $product || ! in_array($where, ['top', 'bottom'], true)) {
            return;
        }

        $others = \App\Models\Product::withTrashed()->whereKeyNot($product->getKey());
        $position = $where === 'top' ? (int) $others->min('sort_order') - 1 : (int) $others->max('sort_order') + 1;
        \App\Models\Product::withTrashed()->whereKey($product->getKey())->toBase()->update(['sort_order' => $position]);
    }

    /**
     * Photos live in their own table, so they are saved right after the product.
     */
    private function syncPhotos(): void
    {
        $product = $this->crud->entry;
        if (! $product) {
            return;
        }

        $request = $this->crud->getRequest();

        // One crop per photo: {"12": {x, y, w, h}, "new:0": {...}}.
        $crops = $request->filled('photo_crops') ? json_decode((string) $request->input('photo_crops'), true) : [];
        $crops = is_array($crops) ? $crops : [];

        // Older forms sent a single crop for the cover.
        $coverCrop = $request->filled('cover_crop') ? json_decode((string) $request->input('cover_crop'), true) : null;
        if (is_array($coverCrop) && $request->filled('cover_photo') && ! array_key_exists((string) $request->input('cover_photo'), $crops)) {
            $crops[(string) $request->input('cover_photo')] = $coverCrop;
        }

        // ["12", "new:0", "7"]: the photos in the order they were arranged.
        $order = $request->filled('photo_order') ? json_decode((string) $request->input('photo_order'), true) : null;
        $order = is_array($order) ? array_values(array_filter($order, fn ($key) => is_string($key) || is_int($key))) : null;

        app(ProductPhotoService::class)->sync(
            $product,
            (array) $request->file('new_photos', []),
            (array) $request->input('remove_photos', []),
            $request->input('cover_photo'),
            $crops,
            $order,
        );
    }
}
