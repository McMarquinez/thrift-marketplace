<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Prologue\Alerts\Facades\Alert;

/**
 * Drag products into the order the shop shows them in ("Featured").
 */
class ProductArrangeController extends Controller
{
    public function index(): View
    {
        $products = Product::query()
            ->where('status', '!=', Product::STATUS_ARCHIVED)
            ->withReservedQuantity()
            ->with('images')
            ->shopOrder()
            ->get();

        return view('admin.product-arrange', ['products' => $products]);
    }

    public function save(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'order' => ['required', 'array', 'max:5000'],
            'order.*' => ['integer'],
        ]);

        Product::arrange($data['order']);
        Alert::success('Saved. The shop now shows products in this order.')->flash();

        return redirect()->route('admin.product.arrange');
    }
}
