<?php

declare(strict_types=1);

/*
 * MOD04 – Thanh toán.
 * Tài khoản nhận chuyển khoản dùng để tạo mã VietQR (khai báo trong .env, không ghi vào code).
 * Bỏ trống số tài khoản thì màn QR quay về chế độ mô phỏng.
 */
return [
    /*
     * Cách xác nhận tiền chuyển khoản:
     * - simulated: nhân viên tự bấm "Đã nhận tiền" (mặc định, máy chưa có key vẫn chạy được).
     * - sepay: SePay gửi webhook khi có tiền vào tài khoản, hệ thống tự xác nhận (nút "Đã nhận tiền" vẫn giữ để dự phòng).
     */
    'provider' => env('PAYMENT_PROVIDER', 'simulated'),

    'sepay' => [
        // API Key khai báo ở mục Webhook trên my.sepay.vn (kiểu xác thực "API Key"). Không ghi key vào code.
        'webhook_api_key' => env('SEPAY_WEBHOOK_API_KEY', ''),
    ],

    'bank' => [
        // Mã BIN ngân hàng theo NAPAS (MB Bank = 970422).
        'bin' => env('PAYMENT_BANK_BIN', ''),
        'name' => env('PAYMENT_BANK_NAME', ''),
        'account_no' => env('PAYMENT_BANK_ACCOUNT', ''),
        'account_name' => env('PAYMENT_BANK_ACCOUNT_NAME', ''),
    ],
];
