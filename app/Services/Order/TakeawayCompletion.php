<?php

declare(strict_types=1);

namespace App\Services\Order;

use App\Enums\OrderChannel;
use App\Enums\OrderItemStatus;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\User;
use App\Services\Payment\OrderPaymentService;

/**
 * Đơn mang về tự hoàn tất, không cần nút riêng:
 * bếp nấu xong → bên giao món bấm "Đã phục vụ" (đưa món cho khách) và khách đã trả đủ tiền.
 * Gọi sau khi giao món và sau khi thu tiền, bước nào xảy ra sau thì đơn hoàn tất ở bước đó.
 */
class TakeawayCompletion
{
    public function __construct(private OrderPaymentService $payments) {}

    public function completeIfDone(Order $order, ?User $user = null): bool
    {
        $order->refresh();

        if ($order->channel !== OrderChannel::TAKEAWAY
            || $order->session_id !== null
            || in_array($order->status, [OrderStatus::COMPLETED, OrderStatus::CANCELLED], true)) {
            return false;
        }

        $statuses = $order->items()
            ->where('status', '!=', OrderItemStatus::CANCELLED)
            ->pluck('status');

        // Phải có món, và mọi món đều đã giao cho khách.
        if ($statuses->isEmpty() || $statuses->contains(fn (OrderItemStatus $status) => $status !== OrderItemStatus::SERVED)) {
            return false;
        }

        if ($this->payments->summary($order)['remaining'] > 0) {
            return false;
        }

        $previousStatus = $order->status;
        $order->update(['status' => OrderStatus::COMPLETED, 'completed_at' => now()]);

        OrderStatusHistory::query()->create([
            'order_id' => $order->getKey(),
            'from_status' => $previousStatus->value,
            'to_status' => OrderStatus::COMPLETED->value,
            'changed_by' => $user?->getKey(),
            'note' => 'Đơn mang về đã giao cho khách và đã thanh toán đủ',
            'created_at' => now(),
        ]);

        return true;
    }
}
