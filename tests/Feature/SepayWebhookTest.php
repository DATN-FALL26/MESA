<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Enums\StationCode;
use App\Helpers\ConstantHelper;
use App\Models\Branch;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Services\Payment\OrderPaymentService;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Concerns\BuildsKitchenOrders;
use Tests\TestCase;

/**
 * MOD04 – SePay webhook tự xác nhận thanh toán QR (giả lập dữ liệu SePay gửi về, không cần mạng).
 */
class SepayWebhookTest extends TestCase
{
    use BuildsKitchenOrders;
    use RefreshDatabase;

    private const API_KEY = 'test-sepay-key';

    private Branch $branch;

    private User $waiter;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ReferenceSeeder::class);
        $this->withoutVite();

        config([
            'payment.provider' => 'sepay',
            'payment.sepay.webhook_api_key' => self::API_KEY,
            'payment.bank' => ['bin' => '970422', 'name' => 'MB Bank', 'account_no' => '0123456789', 'account_name' => 'NGUYEN VAN A'],
        ]);

        $this->branch = $this->createBranch('SEPAY01');
        $this->waiter = $this->createUserWithRole(ConstantHelper::ROLE_WAITER, $this->branch);
    }

    public function test_correct_webhook_marks_the_qr_payment_as_paid(): void
    {
        [$order, $payment] = $this->startQr();

        $this->webhook($this->sepayData($payment))
            ->assertOk()
            ->assertExactJson(['success' => true]);

        $payment->refresh();
        $this->assertSame(PaymentStatus::SUCCESS, $payment->status);
        $this->assertSame('SEPAY-90001', $payment->gateway_txn_id);
        $this->assertNull($payment->confirmed_by);
        $this->assertNotNull($payment->paid_at);
        $this->assertSame('sepay', $payment->gateway_payload['provider']);
        $this->assertSame(0, app(OrderPaymentService::class)->summary($order)['remaining']);

        // Màn QR đang mở hỏi trạng thái thì được báo đã trả và chuyển về trang thanh toán.
        $this->actingAs($this->waiter)
            ->getJson(route('payments.qr.status', $payment))
            ->assertOk()
            ->assertJson(['status' => 'success', 'redirect' => route('payments.show', $order)]);
    }

    public function test_wrong_or_missing_api_key_is_rejected(): void
    {
        [, $payment] = $this->startQr();

        $this->webhook($this->sepayData($payment), 'Apikey sai-key')->assertUnauthorized();
        $this->postJson(route('api.payments.webhook.sepay'), $this->sepayData($payment))->assertUnauthorized();

        $this->assertSame(PaymentStatus::PENDING, $payment->refresh()->status);
    }

    public function test_webhook_is_disabled_when_provider_is_not_sepay(): void
    {
        config(['payment.provider' => 'simulated']);
        [, $payment] = $this->startQr();

        $this->webhook($this->sepayData($payment))->assertNotFound();

        $this->assertSame(PaymentStatus::PENDING, $payment->refresh()->status);
    }

    public function test_the_same_transaction_sent_twice_is_recorded_once(): void
    {
        [, $payment] = $this->startQr();

        $this->webhook($this->sepayData($payment))->assertOk();
        $this->webhook($this->sepayData($payment))->assertOk()->assertExactJson(['success' => true]);

        $this->assertSame(1, Payment::query()->where('gateway_txn_id', 'SEPAY-90001')->count());
        $this->assertSame(PaymentStatus::SUCCESS, $payment->refresh()->status);
    }

    public function test_webhook_after_staff_confirmed_by_hand_is_linked_not_flagged(): void
    {
        [$order, $payment] = $this->startQr();

        // Nhân viên thấy tiền vào điện thoại và bấm "Đã nhận tiền" trước, webhook tới sau.
        $this->actingAs($this->waiter)->post(route('payments.qr.confirm', $payment));
        $this->webhook($this->sepayData($payment))->assertOk();

        $payment->refresh();
        $this->assertSame(PaymentStatus::SUCCESS, $payment->status);
        $this->assertSame('SEPAY-90001', $payment->gateway_txn_id);
        $this->assertSame($this->waiter->id, $payment->confirmed_by);
        $this->assertArrayNotHasKey('needs_review', $payment->gateway_payload);
        $this->assertSame(50_000, (int) $order->payments()->where('status', PaymentStatus::SUCCESS)->sum('amount'));
    }

    public function test_wrong_amount_is_not_marked_paid_and_is_kept_for_review(): void
    {
        [, $payment] = $this->startQr();

        $this->webhook($this->sepayData($payment, ['transferAmount' => 20_000]))->assertOk();

        $payment->refresh();
        $this->assertSame(PaymentStatus::PENDING, $payment->status);
        $this->assertNull($payment->gateway_txn_id);
        $this->assertSame('Số tiền chuyển khoản không khớp với mã QR', $payment->gateway_payload['needs_review']);
    }

    public function test_outgoing_money_or_unrelated_transfer_is_ignored(): void
    {
        [, $payment] = $this->startQr();

        $this->webhook($this->sepayData($payment, ['transferType' => 'out']))->assertOk()->assertExactJson(['success' => true]);
        $this->webhook($this->sepayData($payment, ['code' => null, 'content' => 'NGUYEN VAN A chuyen tien an trua', 'id' => 90002]))
            ->assertOk()
            ->assertExactJson(['success' => true]);

        $this->assertSame(PaymentStatus::PENDING, $payment->refresh()->status);
    }

    public function test_payment_code_is_also_found_in_the_transfer_content(): void
    {
        [, $payment] = $this->startQr();

        $this->webhook($this->sepayData($payment, [
            'code' => null,
            'content' => 'MBVCB.123456.MESA'.$payment->id.' B05.CT tu 0123 VU MINH HUNG',
        ]))->assertOk();

        $this->assertSame(PaymentStatus::SUCCESS, $payment->refresh()->status);
    }

    public function test_customer_paying_after_the_qr_expired_is_still_recorded(): void
    {
        [, $payment] = $this->startQr();

        // Màn QR hết giờ và tự ghi nhận "Hết hạn", nhưng khách đã kịp chuyển tiền.
        $this->travel(6)->minutes();
        $this->actingAs($this->waiter)->get(route('payments.qr', $payment))->assertOk();
        $this->assertSame(PaymentStatus::FAILED, $payment->refresh()->status);

        $this->webhook($this->sepayData($payment))->assertOk();

        $payment->refresh();
        $this->assertSame(PaymentStatus::SUCCESS, $payment->status);
        $this->assertArrayNotHasKey('failure_reason', $payment->gateway_payload);
    }

    public function test_transfer_for_an_order_already_paid_in_cash_is_flagged_not_double_counted(): void
    {
        [$order, $payment] = $this->startQr();

        // Khách đổi ý trả tiền mặt, nhưng vẫn lỡ chuyển khoản theo mã cũ.
        $this->actingAs($this->waiter)->post(route('payments.cash.pay', $order), ['tendered_amount' => 50_000]);
        $this->webhook($this->sepayData($payment))->assertOk();

        $payment->refresh();
        $this->assertSame(PaymentStatus::FAILED, $payment->status);
        $this->assertSame('Order không còn thiếu đúng số tiền này (đã thu bằng cách khác)', $payment->gateway_payload['needs_review']);
        $this->assertSame(50_000, (int) $order->payments()->where('status', PaymentStatus::SUCCESS)->sum('amount'));
    }

    public function test_paid_by_webhook_cancels_other_pending_qr_of_the_order(): void
    {
        [$order, $oldPayment] = $this->startQr();

        // Mã cũ hết hạn, nhân viên tạo mã mới; khách lại chuyển theo mã cũ.
        $this->travel(6)->minutes();
        $this->actingAs($this->waiter)->post(route('payments.start', $order), ['method' => 'qr']);
        $newPayment = Payment::query()->where('order_id', $order->id)->latest('id')->first();
        $this->assertNotSame($oldPayment->id, $newPayment->id);

        $this->webhook($this->sepayData($oldPayment))->assertOk();

        $this->assertSame(PaymentStatus::SUCCESS, $oldPayment->refresh()->status);
        $this->assertSame(PaymentStatus::FAILED, $newPayment->refresh()->status);
    }

    /**
     * @return array{0: Order, 1: Payment}
     */
    private function startQr(): array
    {
        $order = $this->createSentOrder($this->branch, 'B05', [['Phở bò tái', StationCode::PHO]]);
        $this->actingAs($this->waiter)->post(route('payments.start', $order), ['method' => 'qr']);

        return [$order, Payment::query()->where('order_id', $order->id)->latest('id')->firstOrFail()];
    }

    /**
     * Dữ liệu giống SePay gửi về (theo docs.sepay.vn).
     *
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    private function sepayData(Payment $payment, array $override = []): array
    {
        return array_merge([
            'id' => 90001,
            'gateway' => 'MBBank',
            'transactionDate' => now()->format('Y-m-d H:i:s'),
            'accountNumber' => '0123456789',
            'subAccount' => '',
            'code' => 'MESA'.$payment->id,
            'content' => 'MESA'.$payment->id.' B05',
            'transferType' => 'in',
            'description' => 'MESA'.$payment->id.' B05',
            'transferAmount' => (int) $payment->amount,
            'accumulated' => 1_000_000,
            'referenceCode' => 'FT26354000001',
        ], $override);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function webhook(array $data, string $authorization = 'Apikey '.self::API_KEY): TestResponse
    {
        return $this->postJson(route('api.payments.webhook.sepay'), $data, ['Authorization' => $authorization]);
    }
}
