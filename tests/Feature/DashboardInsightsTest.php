<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ItemType;
use App\Enums\StationCode;
use App\Helpers\ConstantHelper;
use App\Models\Branch;
use App\Models\Category;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRole;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\BuildsKitchenOrders;
use Tests\TestCase;

/**
 * Dashboard: lọc theo ngày, giờ cao điểm, top món bán chạy / bán ít, so sánh chi nhánh.
 * Doanh thu chỉ tính tiền đã thu thành công (bỏ QR lỗi / đang chờ).
 */
class DashboardInsightsTest extends TestCase
{
    use BuildsKitchenOrders;
    use RefreshDatabase;

    private Branch $branchA;

    private Branch $branchB;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ReferenceSeeder::class);
        $this->withoutVite();
        $this->travelTo(today()->setTime(10, 15));

        $this->branchA = $this->createBranch('DSA');
        $this->branchB = $this->createBranch('DSB');
        $this->admin = $this->createUserWithRole(ConstantHelper::ROLE_ADMIN);

        $paid = $this->createSentOrder($this->branchA, 'A01', [['Phở bò tái', StationCode::PHO]]);
        $this->payOrderInFull($paid, $this->admin);

        $unpaid = $this->createSentOrder($this->branchA, 'A02', [['Trà đá', StationCode::DRINK]]);
        $this->addPayment($unpaid, 'qr', 970000, 'failed');
        $this->addPayment($unpaid, 'qr', 210000, 'pending');

        $category = Category::query()->create(['name' => 'Danh mục chưa bán', 'is_active' => true]);
        MenuItem::query()->create([
            'category_id' => $category->id,
            'sku' => 'CHUABAN1',
            'name' => 'Món chưa ai gọi',
            'item_type' => ItemType::DISH,
            'station_code' => StationCode::PHO,
            'base_price' => 40000,
            'tax_rate' => 0,
            'is_active' => true,
        ]);

        $other = $this->createSentOrder($this->branchB, 'B01', [['Phở gà', StationCode::PHO]]);
        $this->payOrderInFull($other, $this->admin);
    }

    public function test_day_filter_counts_only_successful_payments(): void
    {
        $response = $this->actingAs($this->admin)
            ->get(route('admin.dashboard', ['branch_id' => $this->branchA->id, 'filter' => 'day']))
            ->assertOk()
            ->assertSee('Theo Ngày')
            ->assertSee('Biểu Đồ Doanh Thu Theo Giờ Hôm Nay');

        $this->assertEquals(50000, $response->viewData('doanhThu'));
        $this->assertSame(2, $response->viewData('tongDon'));
        $this->assertEquals(['cash' => 50000.0, 'transfer' => 0.0], $response->viewData('paymentStats'));
        $this->assertSame('Hôm nay', $response->viewData('periodLabel'));
    }

    public function test_peak_hour_is_reported(): void
    {
        $response = $this->actingAs($this->admin)
            ->get(route('admin.dashboard', ['branch_id' => $this->branchA->id, 'filter' => 'day']))
            ->assertOk()
            ->assertSee('Giờ Cao Điểm');

        $peak = $response->viewData('peakHour');
        $this->assertSame(10, $peak['hour']);
        $this->assertSame(2, $peak['orders']);
        $response->assertSee('Cao điểm: '.$peak['label'], false);

        $this->actingAs($this->admin)
            ->getJson(route('admin.dashboard.hourly_traffic', ['branch_id' => $this->branchA->id]))
            ->assertOk()
            ->assertJsonPath('data.period', 'Hôm nay')
            ->assertJsonPath('data.peak.hour', 10)
            ->assertJsonPath('data.peak.orders', 2);
    }

    public function test_top_and_least_items_include_unsold_items(): void
    {
        $response = $this->actingAs($this->admin)
            ->get(route('admin.dashboard', ['branch_id' => $this->branchA->id, 'filter' => 'day']))
            ->assertOk()
            ->assertSee('Top 5 Món Bán Chạy Nhất')
            ->assertSee('Top 5 Món Bán Ít Nhất');

        $topNames = collect($response->viewData('topItems'))->pluck('name');
        $this->assertTrue($topNames->contains('Phở bò tái'));
        $this->assertFalse($topNames->contains('Món chưa ai gọi'));

        $least = collect($response->viewData('leastItems'));
        $unsold = $least->firstWhere('name', 'Món chưa ai gọi');
        $this->assertNotNull($unsold);
        $this->assertSame(0, (int) $unsold['qty']);
        $this->assertSame(0, (int) $least->first()['qty']);
    }

    public function test_branch_comparison_shows_both_branches(): void
    {
        $response = $this->actingAs($this->admin)
            ->get(route('admin.dashboard', ['branch_id' => $this->branchA->id, 'filter' => 'day']))
            ->assertOk()
            ->assertSee('So Sánh Hiệu Suất Chi Nhánh')
            ->assertSeeInOrder(['Doanh thu đã thu', 'Số bát phở đã bán', 'Món bán chạy'])
            ->assertSee('Chi nhánh dẫn đầu kỳ này')
            ->assertSee('Bấm cột để chọn chi nhánh')
            ->assertSee('Phở bò tái · 1 phần')
            ->assertSee('Phở gà · 1 phần')
            ->assertDontSee('Số đơn hàng');

        $comparison = collect($response->viewData('branchComparison'))->keyBy('name');
        $this->assertEquals(50000, $comparison['Chi nhánh DSA']['revenue']);
        $this->assertEquals(50000, $comparison['Chi nhánh DSB']['revenue']);
        $this->assertSame(2, $comparison['Chi nhánh DSA']['orders']);
        $this->assertSame(1, $comparison['Chi nhánh DSB']['orders']);
        $this->assertSame('Phở bò tái', $comparison['Chi nhánh DSA']['top_item_name']);
        $this->assertSame(1, $comparison['Chi nhánh DSB']['top_item_qty']);
    }

    public function test_only_admin_sees_branch_comparison_even_if_other_roles_can_view_many_branches(): void
    {
        // Quản lý được gán cho cả 2 chi nhánh: xem được cả 2 nhưng không phải Admin.
        $manager = $this->createUserWithRole(ConstantHelper::ROLE_BRANCH_MANAGER, $this->branchA);
        UserRole::query()->create([
            'user_id' => $manager->id,
            'role_id' => Role::query()->where('code', ConstantHelper::ROLE_BRANCH_MANAGER)->value('id'),
            'scope_type' => 'BRANCH',
            'scope_id' => $this->branchB->id,
            'valid_from' => now()->subMinute(),
            'granted_by' => null,
        ]);

        $response = $this->actingAs($manager)
            ->get(route('admin.dashboard', ['branch_id' => $this->branchA->id, 'filter' => 'day']))
            ->assertOk()
            ->assertDontSee('So Sánh Hiệu Suất Chi Nhánh');

        $this->assertGreaterThanOrEqual(2, collect($response->viewData('branches'))->count());
        $this->assertCount(0, $response->viewData('branchComparison'));
    }

    public function test_branch_manager_of_one_branch_does_not_see_comparison(): void
    {
        $manager = $this->createUserWithRole(ConstantHelper::ROLE_BRANCH_MANAGER, $this->branchA);

        $this->actingAs($manager)
            ->get(route('admin.dashboard', ['filter' => 'day']))
            ->assertOk()
            ->assertDontSee('So Sánh Hiệu Suất Chi Nhánh');
    }

    public function test_payment_stats_api_ignores_failed_and_pending_qr(): void
    {
        $this->actingAs($this->admin)
            ->getJson(route('admin.dashboard.payment_stats', ['branch_id' => $this->branchA->id]))
            ->assertOk()
            ->assertDontSee('970000')
            ->assertDontSee('1180000');
    }

    public function test_peak_hour_chart_only_shows_the_6h_to_12h_shift(): void
    {
        // Một đơn lúc 21h (ngoài ca) nhiều hơn giờ 10h vẫn không được tính là cao điểm.
        $now = now()->copy();
        foreach (['A21', 'A22', 'A23'] as $tableCode) {
            $this->travelTo($now->copy()->setTime(21, 5));
            $this->createSentOrder($this->branchA, $tableCode, [['Phở gà', StationCode::PHO]]);
        }
        $this->travelTo($now);

        $response = $this->actingAs($this->admin)
            ->get(route('admin.dashboard', ['branch_id' => $this->branchA->id, 'filter' => 'day']))
            ->assertOk()
            ->assertSee('ca bán 6h–12h');

        $this->assertSame([6, 7, 8, 9, 10, 11], array_column($response->viewData('hourly'), 'hour'));
        $this->assertSame(10, $response->viewData('peakHour')['hour']);

        $this->actingAs($this->admin)
            ->getJson(route('admin.dashboard.hourly_traffic', ['branch_id' => $this->branchA->id]))
            ->assertOk()
            ->assertJsonPath('data.peak.hour', 10)
            ->assertJsonCount(6, 'data.hours');
    }

    public function test_revenue_and_bowl_cards_follow_the_selected_period(): void
    {
        $now = now()->copy();
        $earlierThisYear = $now->copy()->startOfYear()->setTime(9, 0);

        if ($earlierThisYear->isSameDay($now)) {
            $this->markTestSkipped('Hôm nay là ngày đầu năm, không có ngày nào trước đó trong năm.');
        }

        // Một bát phở đã trả tiền từ đầu năm: chỉ tính khi lọc theo năm.
        $this->travelTo($earlierThisYear);
        $older = $this->createSentOrder($this->branchA, 'A09', [['Phở bò tái', StationCode::PHO]]);
        $this->payOrderInFull($older, $this->admin);
        $this->travelTo($now);

        $day = $this->actingAs($this->admin)
            ->get(route('admin.dashboard', ['branch_id' => $this->branchA->id, 'filter' => 'day']))
            ->assertOk()
            ->assertSee('Doanh thu · Hôm nay')
            ->assertSee('Bát phở đã bán · Hôm nay');
        $this->assertEquals(50000, $day->viewData('doanhThu'));
        $this->assertSame(1, $day->viewData('soBatPhoDaBan'));

        $year = $this->actingAs($this->admin)
            ->get(route('admin.dashboard', ['branch_id' => $this->branchA->id, 'filter' => 'year']))
            ->assertOk()
            ->assertSee('Doanh thu · Năm nay')
            ->assertSee('Bát phở đã bán · Năm nay');
        $this->assertEquals(100000, $year->viewData('doanhThu'));
        $this->assertSame(2, $year->viewData('soBatPhoDaBan'));
    }

    private function addPayment(Order $order, string $method, int $amount, string $status): void
    {
        DB::table('payments')->insert([
            'branch_id' => $order->branch_id,
            'order_id' => $order->id,
            'method' => $method,
            'amount' => $amount,
            'status' => $status,
            'paid_at' => $status === 'success' ? now() : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
