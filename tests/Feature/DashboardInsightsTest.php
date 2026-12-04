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
use App\Models\User;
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
            ->assertSee('So Sánh Chi Nhánh');

        $comparison = collect($response->viewData('branchComparison'))->keyBy('name');
        $this->assertEquals(50000, $comparison['Chi nhánh DSA']['revenue']);
        $this->assertEquals(50000, $comparison['Chi nhánh DSB']['revenue']);
        $this->assertSame(2, $comparison['Chi nhánh DSA']['orders']);
        $this->assertSame(1, $comparison['Chi nhánh DSB']['orders']);
    }

    public function test_branch_manager_of_one_branch_does_not_see_comparison(): void
    {
        $manager = $this->createUserWithRole(ConstantHelper::ROLE_BRANCH_MANAGER, $this->branchA);

        $this->actingAs($manager)
            ->get(route('admin.dashboard', ['filter' => 'day']))
            ->assertOk()
            ->assertDontSee('So Sánh Chi Nhánh');
    }

    public function test_payment_stats_api_ignores_failed_and_pending_qr(): void
    {
        $this->actingAs($this->admin)
            ->getJson(route('admin.dashboard.payment_stats', ['branch_id' => $this->branchA->id]))
            ->assertOk()
            ->assertDontSee('970000')
            ->assertDontSee('1180000');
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
