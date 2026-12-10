<?php

namespace App\Http\Controllers\Admin;

use App\Models\DropSubscriber;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * People who signed up for "Notify me". They're added from the storefront,
 * so the admin only lists, exports and removes them.
 *
 * @property-read \Backpack\CRUD\app\Library\CrudPanel\CrudPanel $crud
 */
class DropSubscriberCrudController extends CrudController
{
    use \Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
    use \Backpack\CRUD\app\Http\Controllers\Operations\DeleteOperation;

    public function setup()
    {
        CRUD::setModel(DropSubscriber::class);
        CRUD::setRoute(config('backpack.base.route_prefix').'/drop-subscriber');
        CRUD::setEntityNameStrings('subscriber', 'drop alert subscribers');
        CRUD::addClause('with', 'product');
        // Subscribed first, then newest.
        CRUD::addClause('orderByRaw', 'CASE WHEN unsubscribed_at IS NULL THEN 0 ELSE 1 END');
        CRUD::orderBy('id', 'desc');
    }

    protected function setupListOperation()
    {
        CRUD::addButtonFromView('top', 'send_drop_alert', 'drop_alert_buttons', 'beginning');

        CRUD::column('email')->label('Email');
        CRUD::column('phone')->label('Mobile')->default('');
        CRUD::addColumn([
            'name' => 'status',
            'label' => 'Status',
            'type' => 'model_function',
            'function_name' => 'statusForAdmin',
            'escaped' => false,
            'limit' => 1000,
            'searchLogic' => false,
        ]);
        CRUD::addColumn([
            'name' => 'source',
            'label' => 'Signed up from',
            'type' => 'model_function',
            'function_name' => 'sourceForAdmin',
            'escaped' => false,
            'limit' => 1000,
            'searchLogic' => false,
        ]);
        CRUD::column('created_at')->type('datetime')->label('Joined');
        CRUD::column('last_alerted_at')->type('datetime')->label('Last alert')->default('Never');
    }

    /**
     * Everyone still subscribed, as a CSV: for a Viber community, Messenger
     * broadcast or another email tool.
     */
    public function export(): StreamedResponse
    {
        $filename = 'drop-alert-subscribers-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function (): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Email', 'Mobile', 'Signed up from', 'Joined']);

            DropSubscriber::query()->active()->orderBy('id')->lazyById()->each(function (DropSubscriber $subscriber) use ($out): void {
                fputcsv($out, [
                    self::safeCell($subscriber->email),
                    self::safeCell((string) $subscriber->phone),
                    $subscriber->sourceLabel(),
                    $subscriber->created_at?->format('Y-m-d H:i'),
                ]);
            });

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Stop spreadsheet apps from running text that starts like a formula.
     */
    private static function safeCell(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }
}
