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
        CRUD::field('short_description')->type('textarea');
        CRUD::field('description')->type('textarea');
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

    public function store()
    {
        $response = $this->traitStore();
        $this->syncPhotos();

        return $response;
    }

    public function update()
    {
        $response = $this->traitUpdate();
        $this->syncPhotos();

        return $response;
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

        $crop = $request->filled('cover_crop') ? json_decode((string) $request->input('cover_crop'), true) : null;

        app(ProductPhotoService::class)->sync(
            $product,
            (array) $request->file('new_photos', []),
            (array) $request->input('remove_photos', []),
            $request->input('cover_photo'),
            is_array($crop) ? $crop : null,
        );
    }
}
