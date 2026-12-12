<?php

declare(strict_types=1);

namespace App\Http\Controllers\Inventory;

use App\Enums\BranchStatus;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Warehouse;
use App\Services\Inventory\InventoryReportService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InventoryReportController extends Controller
{
    public function __construct(private readonly InventoryReportService $reports) {}

    public function index(Request $request): View
    {
        return $this->show($request, 'overview');
    }

    public function show(Request $request, string $report): View
    {
        $filters = $request->validate([
            'branch_id' => ['nullable', 'integer'],
            'warehouse_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        return view('inventory.reports.show', [
            'data' => $this->reports->build($report, $filters),
            'catalog' => InventoryReportService::catalog(),
            'branches' => Branch::where('status', BranchStatus::ACTIVE)->orderBy('id')->get(),
            'warehouses' => Warehouse::where('is_active', true)->with('branch')->orderBy('branch_id')->get(),
        ]);
    }
}
