<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\PromotionRequest;
use App\Models\Category;
use App\Models\Promotion;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;

/**
 * @property-read \Backpack\CRUD\app\Library\CrudPanel\CrudPanel $crud
 */
class PromotionCrudController extends CrudController
{
    use \Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\CreateOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\UpdateOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\DeleteOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\ShowOperation;

    public function setup()
    {
        CRUD::setModel(Promotion::class);
        CRUD::setRoute(config('backpack.base.route_prefix').'/promotion');
        CRUD::setEntityNameStrings('promotion', 'promotions');
        CRUD::orderBy('id', 'desc');
    }

    protected function setupListOperation()
    {
        CRUD::column('name');
        CRUD::addColumn([
            'name' => 'code',
            'label' => 'Code',
            'type' => 'model_function',
            'function_name' => 'codeForAdmin',
        ]);
        CRUD::addColumn([
            'name' => 'offer',
            'label' => 'Offer',
            'type' => 'model_function',
            'function_name' => 'label',
        ]);
        CRUD::column('min_subtotal')->type('number')->label('Min. spend')->prefix('PHP ')->decimals(2);
        CRUD::column('starts_at')->type('datetime')->label('Starts');
        CRUD::column('ends_at')->type('datetime')->label('Ends');
        CRUD::addColumn([
            'name' => 'usage',
            'label' => 'Used',
            'type' => 'model_function',
            'function_name' => 'usageForAdmin',
        ]);
        CRUD::addColumn([
            'name' => 'per_customer',
            'label' => 'Per customer',
            'type' => 'model_function',
            'function_name' => 'perCustomerForAdmin',
        ]);
        CRUD::addColumn([
            'name' => 'state',
            'label' => 'Status',
            'type' => 'model_function',
            'function_name' => 'statusForAdmin',
        ]);
    }

    protected function setupShowOperation()
    {
        $this->setupListOperation();
        CRUD::column('description')->label('Shown to customers');
        CRUD::column('usage_limit')->label('Usage limit');
        CRUD::column('is_active')->type('boolean')->label('Switched on');
    }

    protected function setupCreateOperation()
    {
        CRUD::setValidation(PromotionRequest::class);

        CRUD::field('name')->hint('For you and shown in the cart. Example: Holiday Sale');
        CRUD::field('code')->label('Promo code')
            ->hint('What customers type at checkout, e.g. WELCOME10. <strong>Leave empty to apply it automatically</strong> to every cart that qualifies.');
        CRUD::field('type')->type('select_from_array')->options(Promotion::TYPES)->allows_null(false)->default(Promotion::TYPE_PERCENT)
            ->wrapper(['class' => 'form-group col-md-6']);
        CRUD::field('value')->type('number')->label('Amount')->attributes(['step' => '0.01', 'min' => 0])
            ->hint('Percent (e.g. 10) or pesos (e.g. 100). Ignored for free shipping.')
            ->wrapper(['class' => 'form-group col-md-6']);
        CRUD::field('min_subtotal')->type('number')->label('Minimum spend (optional)')->prefix('PHP')
            ->attributes(['step' => '0.01', 'min' => 0])
            ->wrapper(['class' => 'form-group col-md-6']);
        CRUD::addField([
            'name' => 'category_id',
            'label' => 'Only for this category (optional)',
            'type' => 'select',
            'entity' => 'category',
            'model' => Category::class,
            'attribute' => 'name',
            'allows_null' => true,
            'hint' => 'Discount counts only items from this category.',
            'wrapper' => ['class' => 'form-group col-md-6'],
        ]);
        CRUD::field('starts_at')->type('datetime')->label('Starts (optional)')->wrapper(['class' => 'form-group col-md-6']);
        CRUD::field('ends_at')->type('datetime')->label('Ends (optional)')->wrapper(['class' => 'form-group col-md-6']);
        CRUD::field('usage_limit')->type('number')->label('Usage limit (optional)')->attributes(['step' => 1, 'min' => 1])
            ->hint('Total orders that can use it, across all customers. Cancelled and expired orders give their use back.')
            ->wrapper(['class' => 'form-group col-md-6']);
        CRUD::field('per_customer_limit')->type('number')->label('Uses per customer')->attributes(['step' => 1, 'min' => 1])
            ->default(1)
            ->hint('How many orders one customer (by account or email) can use it on. Leave empty for no limit.')
            ->wrapper(['class' => 'form-group col-md-6']);
        CRUD::field('is_active')->type('checkbox')->label('Switched on')->default(true)->wrapper(['class' => 'form-group col-md-12']);
        CRUD::field('description')->type('text')->label('Note for customers (optional)')
            ->hint('Shown in the cart when it applies. Example: Thanks for shopping with your neighbors!');
    }

    protected function setupUpdateOperation()
    {
        $this->setupCreateOperation();
    }
}
