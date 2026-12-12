<?php

namespace App\Http\Controllers;

use App\Models\LoyaltyTransaction;
use App\Models\Order;
use App\Services\LoyaltyService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * "My account": the signed-in customer's points, what they've earned and
 * saved, and their latest orders, with My orders and Rewards one tab away.
 */
class AccountController extends Controller
{
    public function show(Request $request, LoyaltyService $loyalty): View
    {
        $user = $request->user();
        $balance = $user->loyaltyBalance();

        // Only orders that went through count as savings: not ones still
        // waiting for payment, cancelled, expired or refunded.
        $kept = Order::query()
            ->where('user_id', $user->id)
            ->whereIn('status', LoyaltyService::EARNING_STATUSES)
            ->whereNotIn('payment_status', LoyaltyService::VOID_PAYMENT_STATUSES);

        // Earned minus earned points taken back when an order didn't go through.
        $earned = (float) $user->loyaltyTransactions()
            ->whereIn('type', [LoyaltyTransaction::TYPE_EARN, LoyaltyTransaction::TYPE_REVERSE])
            ->sum('points');

        return view('storefront.account', [
            'user' => $user,
            'balance' => $balance,
            'worth' => $loyalty->valueOf(max(0, $balance)),
            'pointsEarned' => max(0, $earned),
            'totalSaved' => (float) (clone $kept)->sum('discount_amount') + (float) (clone $kept)->sum('points_discount'),
            'orderCount' => Order::query()->where('user_id', $user->id)->count(),
            'recentOrders' => Order::query()
                ->where('user_id', $user->id)
                ->with(['items:id,order_id,product_name,quantity', 'payments' => fn ($q) => $q->latest('id')])
                ->latest('id')
                ->limit(3)
                ->get(),
        ]);
    }
}
