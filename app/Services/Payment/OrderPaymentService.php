<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\Enums\OrderItemStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * MOD04 – Thanh toán (INV-19, INV-20, INV-22).
 *
 * Quán thu tiền trước khi ăn: mỗi lần khách trả là một giao dịch (payments).
 * Khách gọi thêm sau khi đã trả thì chỉ thu phần còn thiếu: còn phải trả = tổng món đã gửi bếp − tổng đã trả.
 * Order không bị khóa, không đóng phiên / trả bàn.
 */
class OrderPaymentService
{
    /**
     * Mã QR mô phỏng hết hạn sau số phút này.
     */
    public const QR_EXPIRES_MINUTES = 5;

    /**
     * Tiền tố mã thanh toán trong nội dung chuyển khoản; khai báo giống hệt ở mục cấu hình mã thanh toán của SePay.
     */
    public const PAYMENT_CODE_PREFIX = 'MESA';

    /**
     * Món tính tiền (đã gửi bếp, chưa hủy), tổng tiền, đã trả và còn phải trả của order.
     * Chỉ tính theo số lượng đã gửi bếp: phục vụ bấm +/− mà chưa "Cập nhật bếp" thì chưa tính tiền phần thay đổi.
     * Mỗi món có thêm payable_quantity / payable_total (số lượng và thành tiền được tính).
     *
     * @return array{items: Collection<int, OrderItem>, unservedItems: Collection<int, OrderItem>, unconfirmedItems: Collection<int, OrderItem>, total: int, paid: int, remaining: int}
     */
    public function summary(Order $order): array
    {
        $items = $order->items()
            ->whereNotIn('status', [OrderItemStatus::PENDING, OrderItemStatus::CANCELLED])
            ->with(['modifiers', 'kitchenTicketItems'])
            ->orderBy('id')
            ->get()
            ->each(function (OrderItem $orderItem): void {
                $quantity = (int) $orderItem->quantity;
                $sentQuantity = (int) ($orderItem->kitchenTicketItems->sortBy('id')->last()?->sent_quantity ?? $quantity);

                $orderItem->setAttribute('payable_quantity', $sentQuantity);
                $orderItem->setAttribute('payable_total', $quantity > 0
                    ? (int) round((int) $orderItem->line_total / $quantity * $sentQuantity)
                    : 0);
            });

        $total = max(0, (int) $items->sum('payable_total') - (int) $order->discount_amount);
        $paid = $this->paidAmount($order);

        return [
            'items' => $items,
            'unservedItems' => $items->reject(fn (OrderItem $orderItem): bool => $orderItem->status === OrderItemStatus::SERVED),
            'unconfirmedItems' => $items->filter(fn (OrderItem $orderItem): bool => (int) $orderItem->payable_quantity !== (int) $orderItem->quantity),
            'total' => $total,
            'paid' => $paid,
            'remaining' => max(0, $total - $paid),
        ];
    }

    /**
     * INV-20: thu tiền mặt cho phần còn phải trả.
     * Khách đưa đủ / thừa: ghi nhận đủ và tính tiền thừa. Khách đưa thiếu: chỉ ghi nhận số tiền mặt đó, phần còn lại trả QR.
     */
    public function payCash(Order $order, int $tenderedAmount, User $cashier): Payment
    {
        return DB::transaction(function () use ($order, $tenderedAmount, $cashier): Payment {
            $remaining = $this->lockAndGetRemaining($order);

            if ($tenderedAmount <= 0) {
                throw ValidationException::withMessages([
                    'tendered_amount' => 'Nhập số tiền mặt khách đưa.',
                ]);
            }

            $this->cancelPendingQr($order, 'Đổi sang thanh toán tiền mặt');

            $amount = min($tenderedAmount, $remaining);

            return Payment::query()->create([
                'branch_id' => $order->branch_id,
                'order_id' => $order->getKey(),
                'method' => PaymentMethod::CASH,
                'amount' => $amount,
                'tendered_amount' => $tenderedAmount,
                'change_amount' => $tenderedAmount - $amount,
                'status' => PaymentStatus::SUCCESS,
                'confirmed_by' => $cashier->getKey(),
                'paid_at' => now(),
            ]);
        });
    }

    /**
     * INV-20 / INV-22: tạo (hoặc dùng lại) giao dịch QR đang chờ cho phần còn phải trả.
     */
    public function startQr(Order $order, string $transferNote): Payment
    {
        return DB::transaction(function () use ($order, $transferNote): Payment {
            $remaining = $this->lockAndGetRemaining($order);

            $pending = $this->pendingQr($order);

            if ($pending !== null && ! $this->isExpired($pending) && (int) $pending->amount === $remaining) {
                return $pending;
            }

            if ($pending !== null) {
                $this->markFailed($pending, $this->isExpired($pending) ? 'expired' : 'Số tiền thay đổi, tạo mã mới');
            }

            $payment = Payment::query()->create([
                'branch_id' => $order->branch_id,
                'order_id' => $order->getKey(),
                'method' => PaymentMethod::QR,
                'amount' => $remaining,
                'status' => PaymentStatus::PENDING,
                'gateway_payload' => [
                    'expires_at' => now()->addMinutes(self::QR_EXPIRES_MINUTES)->toIso8601String(),
                ],
            ]);

            // Nội dung chuyển khoản bắt đầu bằng mã thanh toán MESA<mã giao dịch> (liền, không dấu cách)
            // để SePay tách được mã và báo về webhook; phần sau là bàn / mang về cho nhân viên dễ đối chiếu.
            $payment->update([
                'gateway_payload' => array_merge($payment->gateway_payload ?? [], [
                    'transfer_note' => VietQrPayload::cleanNote(self::paymentCode($payment).' '.$transferNote),
                ]),
            ]);

            return $payment;
        });
    }

    /**
     * Mã thanh toán in trong nội dung chuyển khoản, ví dụ MESA123.
     */
    public static function paymentCode(Payment $payment): string
    {
        return self::PAYMENT_CODE_PREFIX.$payment->getKey();
    }

    /**
     * SePay báo có tiền chuyển vào tài khoản cho giao dịch QR $paymentId.
     * Trả về kết quả xử lý để ghi log: paid | duplicate | not_found | amount_mismatch | needs_review.
     *
     * - Chống ghi trùng: mỗi giao dịch SePay chỉ được ghi một lần (gateway_txn_id là unique).
     * - Số tiền phải đúng bằng số tiền của giao dịch QR, lệch thì để nhân viên kiểm tra tay.
     * - Khách trả sau khi mã đã hết hạn: tiền đã vào tài khoản nên vẫn ghi nhận nếu order còn thiếu đúng số đó.
     *
     * @param  array<string, mixed>  $webhook
     */
    public function confirmFromSepay(int $paymentId, int $transferAmount, string $gatewayTxnId, array $webhook): string
    {
        if (Payment::query()->where('gateway_txn_id', $gatewayTxnId)->exists()) {
            return 'duplicate';
        }

        return DB::transaction(function () use ($paymentId, $transferAmount, $gatewayTxnId, $webhook): string {
            $payment = Payment::query()
                ->whereKey($paymentId)
                ->where('method', PaymentMethod::QR)
                ->lockForUpdate()
                ->first();

            if ($payment === null) {
                return 'not_found';
            }

            Order::query()->lockForUpdate()->findOrFail($payment->order_id);
            $remaining = $this->summary($payment->order)['remaining'];
            $sepay = array_intersect_key($webhook, array_flip([
                'id', 'gateway', 'transactionDate', 'accountNumber', 'code', 'content', 'transferAmount', 'referenceCode',
            ]));

            // Nhân viên đã bấm "Đã nhận tiền" trước khi webhook tới: đây chính là khoản tiền đó, gắn mã giao dịch ngân hàng vào.
            if ($payment->status === PaymentStatus::SUCCESS
                && str_starts_with((string) $payment->gateway_txn_id, 'MOCK-')
                && $transferAmount === (int) $payment->amount) {
                $payment->update([
                    'gateway_txn_id' => $gatewayTxnId,
                    'gateway_payload' => array_merge($payment->gateway_payload ?? [], ['provider' => 'sepay', 'sepay' => $sepay]),
                ]);

                return 'duplicate';
            }

            $problem = match (true) {
                $payment->status === PaymentStatus::SUCCESS => 'Giao dịch đã được xác nhận trước đó, khách chuyển thêm một lần',
                $transferAmount !== (int) $payment->amount => 'Số tiền chuyển khoản không khớp với mã QR',
                $remaining !== (int) $payment->amount => 'Order không còn thiếu đúng số tiền này (đã thu bằng cách khác)',
                default => null,
            };

            if ($problem !== null) {
                // Tiền đã vào tài khoản nhưng không tự ghi nhận được: lưu lại để quản lý đối soát / hoàn tiền.
                $payment->update([
                    'gateway_payload' => array_merge($payment->gateway_payload ?? [], [
                        'needs_review' => $problem,
                        'sepay_unmatched' => [...($payment->gateway_payload['sepay_unmatched'] ?? []), $sepay],
                    ]),
                ]);

                return $transferAmount !== (int) $payment->amount ? 'amount_mismatch' : 'needs_review';
            }

            $payload = $payment->gateway_payload ?? [];
            unset($payload['failure_reason'], $payload['failed_at']);

            $payment->update([
                'status' => PaymentStatus::SUCCESS,
                'gateway_txn_id' => $gatewayTxnId,
                'gateway_payload' => array_merge($payload, ['provider' => 'sepay', 'sepay' => $sepay]),
                'confirmed_by' => null,
                'paid_at' => now(),
            ]);

            // Đã trả đủ: mã QR khác còn đang chờ của order này không dùng nữa.
            $payment->order->payments()
                ->whereKeyNot($payment->getKey())
                ->where('method', PaymentMethod::QR)
                ->where('status', PaymentStatus::PENDING)
                ->get()
                ->each(fn (Payment $other) => $this->markFailed($other, 'Order đã được thanh toán qua giao dịch khác'));

            return 'paid';
        });
    }

    /**
     * INV-20: nhân viên order xác nhận đã nhận tiền chuyển khoản (mô phỏng).
     */
    public function confirmQr(Payment $payment, User $cashier): Payment
    {
        // Mã đã hết hạn: ghi nhận "Hết hạn" trước (ngoài giao dịch để không bị hoàn tác khi báo lỗi).
        if ($payment->status === PaymentStatus::PENDING && $this->isExpired($payment)) {
            $this->markFailed($payment, 'expired');

            throw ValidationException::withMessages(['payment' => 'Mã QR đã hết hạn. Vui lòng tạo mã mới hoặc đổi phương thức.']);
        }

        if ($payment->status === PaymentStatus::PENDING && (int) $payment->amount !== $this->summary($payment->order)['remaining']) {
            $this->markFailed($payment, 'Số tiền thay đổi, tạo mã mới');

            throw ValidationException::withMessages(['payment' => 'Số tiền cần thanh toán đã thay đổi. Vui lòng tạo mã QR mới.']);
        }

        return DB::transaction(function () use ($payment, $cashier): Payment {
            $remaining = $this->lockAndGetRemaining($payment->order);
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->getKey());

            if ($payment->status !== PaymentStatus::PENDING || (int) $payment->amount !== $remaining) {
                throw ValidationException::withMessages(['payment' => 'Giao dịch này đã được xử lý.']);
            }

            $payment->update([
                'status' => PaymentStatus::SUCCESS,
                'gateway_txn_id' => 'MOCK-'.Str::upper(Str::random(12)),
                'confirmed_by' => $cashier->getKey(),
                'paid_at' => now(),
            ]);

            return $payment;
        });
    }

    /**
     * INV-22: ghi nhận giao dịch QR thất bại / hết hạn.
     */
    public function failQr(Payment $payment, string $reason): void
    {
        if ($payment->status === PaymentStatus::PENDING) {
            $this->markFailed($payment, $this->isExpired($payment) ? 'expired' : $reason);
        }
    }

    public function pendingQr(Order $order): ?Payment
    {
        return $order->payments()
            ->where('method', PaymentMethod::QR)
            ->where('status', PaymentStatus::PENDING)
            ->latest('id')
            ->first();
    }

    public function isExpired(Payment $payment): bool
    {
        $expiresAt = $payment->gateway_payload['expires_at'] ?? null;

        return $expiresAt !== null && now()->greaterThanOrEqualTo($expiresAt);
    }

    /**
     * Nhãn trạng thái giao dịch để hiển thị: Đang chờ / Thành công / Thất bại / Hết hạn.
     */
    public static function statusLabel(Payment $payment): string
    {
        return match (true) {
            $payment->status === PaymentStatus::SUCCESS => 'Thành công',
            $payment->status === PaymentStatus::PENDING => 'Đang chờ',
            ($payment->gateway_payload['failure_reason'] ?? null) === 'expired' => 'Hết hạn',
            $payment->status === PaymentStatus::REFUNDED => 'Đã hoàn tiền',
            default => 'Thất bại',
        };
    }

    private function paidAmount(Order $order): int
    {
        return (int) $order->payments()->where('status', PaymentStatus::SUCCESS)->sum('amount');
    }

    /**
     * Khóa order để hai nhân viên không thu trùng, rồi tính lại số còn phải trả.
     */
    private function lockAndGetRemaining(Order $order): int
    {
        Order::query()->lockForUpdate()->findOrFail($order->getKey());
        $remaining = $this->summary($order)['remaining'];

        if ($remaining <= 0) {
            throw ValidationException::withMessages(['payment' => 'Order này đã được thanh toán đủ.']);
        }

        return $remaining;
    }

    private function cancelPendingQr(Order $order, string $reason): void
    {
        $pending = $this->pendingQr($order);

        if ($pending !== null) {
            $this->markFailed($pending, $reason);
        }
    }

    private function markFailed(Payment $payment, string $reason): void
    {
        $payment->update([
            'status' => PaymentStatus::FAILED,
            'gateway_payload' => array_merge($payment->gateway_payload ?? [], [
                'failure_reason' => $reason,
                'failed_at' => now()->toIso8601String(),
            ]),
        ]);
    }
}
