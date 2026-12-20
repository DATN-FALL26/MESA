<?php

declare(strict_types=1);

namespace App\Http\Controllers\Payment;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\Order\TakeawayCompletion;
use App\Services\Payment\OrderPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * MOD04 – SePay báo có tiền chuyển khoản vào tài khoản của quán (webhook).
 *
 * Cấu hình trên my.sepay.vn: kiểu xác thực "API Key" → SePay gửi header "Authorization: Apikey <key>".
 * SePay coi là gửi thành công khi nhận HTTP 200/201 kèm {"success": true}; lỗi kết nối hoặc lỗi máy chủ thì SePay gửi lại.
 */
class SepayWebhookController extends Controller
{
    public function __invoke(Request $request, OrderPaymentService $payments, TakeawayCompletion $takeaway): JsonResponse
    {
        $apiKey = (string) config('payment.sepay.webhook_api_key');

        if (config('payment.provider') !== 'sepay' || $apiKey === '') {
            return response()->json(['success' => false, 'message' => 'SePay chưa được bật.'], 404);
        }

        if (! hash_equals('Apikey '.$apiKey, (string) $request->header('Authorization'))) {
            Log::warning('SePay webhook: sai API key', ['ip' => $request->ip()]);

            return response()->json(['success' => false], 401);
        }

        $paymentId = $this->paymentId($request);

        Log::info('SePay webhook: nhận giao dịch', [
            'sepay_id' => $request->input('id'),
            'type' => $request->input('transferType'),
            'code' => $request->input('code'),
            'content' => $request->input('content'),
            'amount' => $request->input('transferAmount'),
            'payment_id' => $paymentId,
        ]);

        // Không phải tiền vào, hoặc không có mã MESA<số>: không liên quan tới MESA, báo đã nhận để SePay không gửi lại.
        if ($request->input('transferType') !== 'in' || $paymentId === null || ! is_numeric($request->input('id'))) {
            return response()->json(['success' => true]);
        }

        $result = $payments->confirmFromSepay(
            $paymentId,
            (int) $request->input('transferAmount'),
            'SEPAY-'.$request->input('id'),
            $request->all(),
        );

        if ($result === 'paid') {
            // Đơn mang về đã giao món trước: thu đủ tiền là đơn tự hoàn tất.
            $takeaway->completeIfDone(Payment::query()->findOrFail($paymentId)->order);
        } elseif ($result !== 'duplicate') {
            Log::warning('SePay webhook: tiền đã vào nhưng không tự ghi nhận được', [
                'result' => $result,
                'payment_id' => $paymentId,
                'sepay_id' => $request->input('id'),
                'amount' => $request->input('transferAmount'),
            ]);
        }

        return response()->json(['success' => true]);
    }

    /**
     * Lấy mã giao dịch từ trường code (SePay đã tách theo tiền tố), không có thì tìm trong nội dung chuyển khoản.
     */
    private function paymentId(Request $request): ?int
    {
        $prefix = preg_quote(OrderPaymentService::PAYMENT_CODE_PREFIX, '/');

        foreach ([$request->input('code'), $request->input('content')] as $text) {
            if (is_string($text) && preg_match('/\b'.$prefix.'(\d{1,18})\b/i', $text, $match)) {
                return (int) $match[1];
            }
        }

        return null;
    }
}
