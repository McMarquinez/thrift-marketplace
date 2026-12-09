<?php

namespace App\Http\Controllers\Admin;

use App\Models\ContactMessage;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;
use Backpack\CRUD\app\Library\Widget;

/**
 * Inbox for messages sent from the storefront's Contact Us page. Messages
 * are not created or rewritten here: admins read them, set a status and
 * keep an internal note.
 *
 * @property-read \Backpack\CRUD\app\Library\CrudPanel\CrudPanel $crud
 */
class ContactMessageCrudController extends CrudController
{
    use \Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\ShowOperation { show as traitShow; }
    use \Backpack\CRUD\app\Http\Controllers\Operations\UpdateOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\DeleteOperation;

    public function setup()
    {
        CRUD::setModel(ContactMessage::class);
        CRUD::setRoute(config('backpack.base.route_prefix').'/contact-message');
        CRUD::setEntityNameStrings('message', 'messages');
        // Unhandled first, then newest.
        CRUD::addClause('orderByRaw', "CASE status WHEN 'new' THEN 0 WHEN 'read' THEN 1 ELSE 2 END");
        CRUD::orderBy('id', 'desc');
    }

    public function show($id)
    {
        ContactMessage::query()->find($id)?->markRead();

        return $this->traitShow($id);
    }

    protected function setupListOperation()
    {
        CRUD::column('created_at')->type('datetime')->label('Received');
        CRUD::addColumn([
            'name' => 'status',
            'label' => 'Status',
            'type' => 'model_function',
            'function_name' => 'statusForAdmin',
            'escaped' => false,
            'limit' => 1000,
        ]);
        CRUD::addColumn([
            'name' => 'name',
            'label' => 'From',
            'type' => 'model_function',
            'function_name' => 'senderForAdmin',
            'escaped' => false,
            'limit' => 1000,
            'searchLogic' => function ($query, $column, $searchTerm) {
                $query->orWhere('name', 'like', "%{$searchTerm}%")
                    ->orWhere('email', 'like', "%{$searchTerm}%");
            },
        ]);
        CRUD::addColumn([
            'name' => 'topic',
            'label' => 'Topic',
            'type' => 'model_function',
            'function_name' => 'topicLabel',
            'limit' => 100,
            'searchLogic' => false,
        ]);
        CRUD::column('order_number')->label('Order');
        CRUD::addColumn([
            'name' => 'message',
            'label' => 'Message',
            'type' => 'model_function',
            'function_name' => 'previewForAdmin',
            'escaped' => false,
            'limit' => 1000,
            'searchLogic' => function ($query, $column, $searchTerm) {
                $query->orWhere('message', 'like', "%{$searchTerm}%");
            },
        ]);

        // Status tabs (?status=new). The search request carries the query string along.
        $status = request()->query('status');
        if (is_string($status) && array_key_exists($status, ContactMessage::STATUSES)) {
            CRUD::addClause('where', 'status', $status);
        }

        Widget::add([
            'type' => 'view',
            'view' => 'admin.contact-message-tabs',
            'section' => 'before_content',
            'current' => is_string($status) ? $status : '',
            'counts' => ContactMessage::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
        ]);
    }

    protected function setupShowOperation()
    {
        CRUD::set('show.setFromDb', false);

        CRUD::column('created_at')->type('datetime')->label('Received');
        CRUD::addColumn([
            'name' => 'status',
            'label' => 'Status',
            'type' => 'model_function',
            'function_name' => 'statusForAdmin',
            'escaped' => false,
            'limit' => 1000,
        ]);
        CRUD::addColumn([
            'name' => 'name',
            'label' => 'From',
            'type' => 'model_function',
            'function_name' => 'senderForAdmin',
            'escaped' => false,
            'limit' => 1000,
        ]);
        CRUD::column('phone')->label('Phone');
        CRUD::addColumn([
            'name' => 'topic',
            'label' => 'Topic',
            'type' => 'model_function',
            'function_name' => 'topicLabel',
            'limit' => 100,
        ]);
        CRUD::column('order_number')->label('Order number');
        CRUD::addColumn([
            'name' => 'message',
            'label' => 'Message',
            'type' => 'model_function',
            'function_name' => 'messageForAdmin',
            'escaped' => false,
            'limit' => 100000,
        ]);
        CRUD::column('admin_note')->label('Internal note')->limit(100000);
        CRUD::addColumn([
            'name' => 'reply',
            'label' => 'Reply',
            'type' => 'model_function',
            'function_name' => 'replyLinkForAdmin',
            'escaped' => false,
            'limit' => 1000,
        ]);
    }

    protected function setupUpdateOperation()
    {
        CRUD::setValidation([
            'status' => 'required|in:'.implode(',', array_keys(ContactMessage::STATUSES)),
            'admin_note' => 'nullable|string|max:5000',
        ]);

        CRUD::field('status')->type('select_from_array')->options(ContactMessage::STATUSES)->allows_null(false);
        CRUD::field('admin_note')->type('textarea')->label('Internal note')
            ->hint('Only admins see this. Example: Replied by email, refund sent.');
    }
}
