<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\LoyaltyAdjustmentRequest;
use App\Models\LoyaltyTransaction;
use App\Models\User;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;

/**
 * Rewards points history. Entries are never edited or deleted: to fix a
 * balance, add an adjustment (positive or negative).
 *
 * @property-read \Backpack\CRUD\app\Library\CrudPanel\CrudPanel $crud
 */
class LoyaltyTransactionCrudController extends CrudController
{
    use \Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\CreateOperation { store as traitStore; }

    public function setup()
    {
        CRUD::setModel(LoyaltyTransaction::class);
        CRUD::setRoute(config('backpack.base.route_prefix').'/loyalty-transaction');
        CRUD::setEntityNameStrings('points adjustment', 'rewards points');
        CRUD::orderBy('id', 'desc');
    }

    protected function setupListOperation()
    {
        CRUD::column('created_at')->type('datetime')->label('Date');
        CRUD::addColumn([
            'name' => 'user_id',
            'label' => 'Customer',
            'type' => 'model_function',
            'function_name' => 'customerForAdmin',
            'searchLogic' => function ($query, $column, $searchTerm) {
                $query->orWhereHas('user', fn ($q) => $q
                    ->where('name', 'like', "%{$searchTerm}%")
                    ->orWhere('email', 'like', "%{$searchTerm}%"));
            },
        ]);
        CRUD::addColumn([
            'name' => 'type',
            'label' => 'What',
            'type' => 'model_function',
            'function_name' => 'typeLabel',
        ]);
        CRUD::addColumn([
            'name' => 'points',
            'label' => 'Points',
            'type' => 'model_function',
            'function_name' => 'pointsForAdmin',
        ]);
        CRUD::addColumn([
            'name' => 'order_id',
            'label' => 'Order',
            'type' => 'model_function',
            'function_name' => 'orderNumberForAdmin',
            'searchLogic' => function ($query, $column, $searchTerm) {
                $query->orWhereHas('order', fn ($q) => $q->where('order_number', 'like', "%{$searchTerm}%"));
            },
        ]);
        CRUD::column('note');
        CRUD::addColumn([
            'name' => 'balance',
            'label' => 'Customer balance now',
            'type' => 'model_function',
            'function_name' => 'balanceForAdmin',
        ]);
    }

    protected function setupCreateOperation()
    {
        CRUD::setValidation(LoyaltyAdjustmentRequest::class);

        CRUD::addField([
            'name' => 'user_id',
            'label' => 'Customer',
            'type' => 'select',
            'entity' => 'user',
            'model' => User::class,
            'attribute' => 'email',
            'options' => fn ($query) => $query->orderBy('email')->get(),
        ]);
        CRUD::field('points')->type('number')->attributes(['step' => '0.01'])
            ->hint('Positive to give points (e.g. 50 or 2.5), negative to take them away (e.g. -20).');
        CRUD::field('note')->type('text')->label('Reason')
            ->hint('Shown to the customer in their rewards history. Example: Thanks for your review!');
    }

    public function store()
    {
        $this->crud->getRequest()->merge(['type' => LoyaltyTransaction::TYPE_ADJUST, 'order_id' => null]);
        $this->crud->addField(['name' => 'type', 'type' => 'hidden']);
        $this->crud->addField(['name' => 'order_id', 'type' => 'hidden']);

        return $this->traitStore();
    }
}
