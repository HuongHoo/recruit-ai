<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Admin confirms package orders once the bank transfer has arrived, or cancels those that never get paid.
 */
class OrderController extends Controller
{
    public function index(Request $request): View
    {
        $request->validate(['status' => ['nullable', Rule::enum(OrderStatus::class)]]);
        $status = $request->query('status', OrderStatus::Pending->value);

        return view('admin.orders.index', [
            'orders' => Order::query()->with('user.company')->withCount('packages')
                ->where('status', $status)->latest()->paginate(20)->withQueryString(),
            'status' => $status,
        ]);
    }

    public function confirm(Request $request, Order $order): RedirectResponse
    {
        abort_unless($order->status === OrderStatus::Pending, 422);
        $order->markPaid($request->user(), 'admin');
        $promoted = $order->packages()->whereNotNull('activated_at')->count();

        return back()->with('status', "Đã xác nhận thanh toán đơn {$order->code}".($promoted > 0 ? " và đẩy {$promoted} gói lên tin đã chọn." : '.'));
    }

    /**
     * Cancels an order whose transfer never arrived, so it stops waiting in the queue.
     */
    public function cancel(Order $order): RedirectResponse
    {
        abort_unless($order->status === OrderStatus::Pending, 422);
        $order->update(['status' => OrderStatus::Cancelled]);

        return back()->with('status', "Đã hủy đơn {$order->code}.");
    }
}
