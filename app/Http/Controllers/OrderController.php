<?php

namespace App\Http\Controllers;

use App\Models\DiningTable;
use Illuminate\Support\Facades\DB;
use App\Models\OrderBatch;
use App\Services\Kitchen\KitchenTicketDispatcher;
use App\Enums\ItemType;
use App\Helpers\ConstantHelper;
use App\Models\User;
use App\Services\Auth\BranchAccessService;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use App\Enums\OrderChannel;
use App\Enums\OrderItemStatus;
use App\Enums\OrderStatus;
use App\Enums\BatchStatus;
use App\Enums\PaymentStatus;
use App\Enums\TicketItemStatus;
use App\Enums\TicketStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\Order\TakeawayCompletion;

class OrderController extends Controller
{
    public function __construct(private BranchAccessService $branchAccess) {}

    public function index(Request $request)
    {
        $branchId = $this->currentBranchId($request, ConstantHelper::PERM_ORDER_VIEW);
        $tables = DiningTable::where('branch_id', $branchId)
            ->where('is_active', 1)
            ->orderBy('sort_order')
            ->get();

        // Lấy các bàn đang có Dining Session mở
        $occupiedTables = DB::table('session_tables')
            ->join(
                'dining_sessions',
                'session_tables.session_id',
                '=',
                'dining_sessions.id'
            )
            ->where('dining_sessions.branch_id', $branchId)
            ->where('dining_sessions.status', 'open')
            ->whereNull('session_tables.left_at')
            ->select(
                'session_tables.table_id',
                'dining_sessions.id as session_id',
                'dining_sessions.guest_count',
                'dining_sessions.opened_at'
            )
            ->get()
            ->keyBy('table_id');

        return view('orders.index', compact(
            'tables',
            'occupiedTables'
        ));
    }

    public function openTable(Request $request, $tableId)
{
    $branchId = $this->currentBranchId($request, ConstantHelper::PERM_ORDER_CREATE);
    $table = DB::table('dining_tables')
        ->where('id', $tableId)
        ->where('branch_id', $branchId)
        ->where('is_active', 1)
        ->first();

    abort_if(!$table, 404);

    $sessionId = DB::transaction(function () use ($table, $request) {

        // Khóa bàn để tránh 2 người cùng mở một bàn
        DB::table('dining_tables')
            ->where('id', $table->id)
            ->lockForUpdate()
            ->first();


        // Kiểm tra xem bàn đã có Dining Session mở chưa
        $existingSession = DB::table('session_tables')
            ->join(
                'dining_sessions',
                'session_tables.session_id',
                '=',
                'dining_sessions.id'
            )
            ->where('session_tables.table_id', $table->id)
            ->where('dining_sessions.status', 'open')
            ->whereNull('session_tables.left_at')
            ->select('dining_sessions.id')
            ->first();


        // Nếu bàn đã được mở rồi thì dùng lại Session cũ
        if ($existingSession) {
            return $existingSession->id;
        }


        // Tạo Dining Session mới
        $sessionId = DB::table('dining_sessions')->insertGetId([
            'branch_id'   => $table->branch_id,
            'opened_by'   => $request->user()->getKey(),
            'opened_at'   => now(),
            'closed_at'   => null,
            'guest_count' => 1,
            'status'      => 'open',
            'note'        => null,
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);


        // Gắn bàn vào Dining Session
        DB::table('session_tables')->insert([
            'session_id' => $sessionId,
            'table_id'   => $table->id,
            'joined_at'  => now(),
            'left_at'    => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);


        return $sessionId;
    });


    // Đi vào màn gọi món của bàn vừa mở
    return redirect()->route(
        'orders.session',
        $sessionId
    );
}

    private function currentBranchId(Request $request, string $permission): int
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $branchId = $request->filled('branch_id')
            ? $request->integer('branch_id')
            : $request->session()->get('branch_id');

        if (! is_numeric($branchId)) {
            $accessibleBranchIds = $this->branchAccess->accessibleBranchIds($user, [$permission]);
            if (is_array($accessibleBranchIds) && count($accessibleBranchIds) === 1) {
                $branchId = $accessibleBranchIds[0];
            } else {
                abort(422, 'Vui lòng chọn chi nhánh trước khi thao tác.');
            }
        }

        $branchId = (int) $branchId;
        $this->branchAccess->authorizeBranch($user, $branchId, [$permission]);
        $request->session()->put('branch_id', $branchId);

        return $branchId;
    }

    public function showSession($sessionId)
{
    $session = DB::table('dining_sessions')
        ->join(
            'session_tables',
            'dining_sessions.id',
            '=',
            'session_tables.session_id'
        )
        ->join(
            'dining_tables',
            'session_tables.table_id',
            '=',
            'dining_tables.id'
        )
        ->where('dining_sessions.id', $sessionId)
        ->where('dining_sessions.status', 'open')
        ->whereNull('session_tables.left_at')
        ->select(
            'dining_sessions.id as session_id',
            'dining_sessions.guest_count',
            'dining_sessions.opened_at',
            'dining_tables.id as table_id',
            'dining_tables.code as table_code',
            'dining_tables.seats'
        )
        ->first();

    abort_if(!$session, 404);
$menuItems = DB::table('menu_items')
    ->where('is_active', 1)
    ->orderBy('category_id')
    ->orderBy('name')
    ->get();

$order = DB::table('orders')
    ->where('session_id', $sessionId)
    ->whereNotIn('status', ['completed', 'cancelled'])
    ->first();

    $orderItems = collect();

if ($order) {
    $orderItems = DB::table('order_items')
        ->leftJoin(
            'kitchen_ticket_items',
            'order_items.id',
            '=',
            'kitchen_ticket_items.order_item_id'
        )
        ->leftJoin(
    'menu_items',
    'order_items.menu_item_id',
    '=',
    'menu_items.id'
)
        ->where('order_items.order_id', $order->id)
        ->where('order_items.status', '!=', 'cancelled')
       ->select(
    'order_items.*',
    'kitchen_ticket_items.status as kitchen_status',
    'kitchen_ticket_items.updated_at as kitchen_updated_at',
    'menu_items.item_type'
)
        ->orderBy('order_items.id')
        ->get();
}

$pageLabel = 'Bàn '.$session->table_code;
$cancelPlan = $order !== null ? $this->orderCancelPlan($order) : null;
$canCancelOrder = $cancelPlan !== null && $cancelPlan['error'] === null;
$cancelWholeOrder = $canCancelOrder && $cancelPlan['whole_order'];

return view('orders.session', compact(
    'session',
    'menuItems',
    'order',
    'orderItems',
    'pageLabel',
    'canCancelOrder',
    'cancelWholeOrder'
));


}

public function startOrder($sessionId)
{
    $session = DB::table('dining_sessions')
        ->where('id', $sessionId)
        ->where('status', 'open')
        ->first();

    abort_if(!$session, 404);

    $existingOrder = DB::table('orders')
        ->where('session_id', $sessionId)
        ->whereNotIn('status', ['completed', 'cancelled'])
        ->first();

    if ($existingOrder) {
        return redirect()->route('orders.session', $sessionId);
    }

    DB::table('orders')->insert([
        'branch_id'       => $session->branch_id,
        'session_id'      => $sessionId,
        'order_no'        => 'ORD-' . now()->format('YmdHis'),
        'channel'         => 'dine_in',
        'status'          => 'draft',
        'subtotal'        => 0,
        'discount_amount' => 0,
        'tax_amount'      => 0,
        'total_amount'    => 0,
        'created_by'      => null,
        'created_at'      => now(),
        'updated_at'      => now(),
    ]);

    return redirect()->route('orders.session', $sessionId);
}

public function addItem($orderId, $menuItemId)
{
    // Lấy Order hiện tại
    $order = DB::table('orders')
        ->where('id', $orderId)
        ->whereNotIn('status', ['completed', 'cancelled'])
        ->first();

    abort_if(!$order, 404);

    // Lấy món trong menu
    $menuItem = DB::table('menu_items')
        ->where('id', $menuItemId)
        ->where('is_active', 1)
        ->first();

    abort_if(!$menuItem, 404);
$isReadyMade = in_array(
    $menuItem->item_type,
    [
        ItemType::DRINK->value,
        ItemType::SIDE->value,
    ],
    true
);

    DB::transaction(function () use ($order, $menuItem, $isReadyMade) {

        /*
        |--------------------------------------------------------------------------
        | 1. Ưu tiên tìm món pending
        |--------------------------------------------------------------------------
        | Nếu khách đang gọi thêm nhưng chưa gửi bếp,
        | chỉ tăng số lượng dòng pending đó.
        */
        $pendingItem = DB::table('order_items')
            ->where('order_id', $order->id)
            ->where('menu_item_id', $menuItem->id)
            ->where('status', 'pending')
            ->whereNull('batch_id')
            ->whereNull('variant_id')
            ->first();

        if ($pendingItem) {

            $newQuantity = $pendingItem->quantity + 1;

            DB::table('order_items')
                ->where('id', $pendingItem->id)
                ->update([
                    'quantity' => $newQuantity,
                    'line_total' => $pendingItem->unit_price_snapshot * $newQuantity,
                    'updated_at' => now(),
                ]);

        } else {

            /*
            |--------------------------------------------------------------------------
            | 2. Tìm món đã gửi nhưng bếp chưa làm
            |--------------------------------------------------------------------------
            */
           $editableBatchItem = DB::table('order_items')
    ->leftJoin(
        'kitchen_ticket_items',
        'order_items.id',
        '=',
        'kitchen_ticket_items.order_item_id'
    )
    ->where('order_items.order_id', $order->id)
    ->where('order_items.menu_item_id', $menuItem->id)
    ->whereNull('order_items.variant_id')
    ->whereNotNull('order_items.batch_id')
    ->when(
        $isReadyMade,
        function ($query) {
            // Nước / quẩy / SIDE:
            // dù đã gửi, đang làm hay hoàn thành vẫn sửa batch hiện tại
            $query->whereIn('order_items.status', [
                'sent',
                'preparing',
                'ready',
            ]);
        },
        function ($query) {
            // Món phải chế biến:
            // chỉ sửa khi đã gửi nhưng bếp chưa bắt đầu
            $query
                ->where('order_items.status', 'sent')
                ->where('kitchen_ticket_items.status', 'new');
        }
    )
    ->select('order_items.*')
    ->orderByDesc('order_items.id')
    ->first();

if ($editableBatchItem) {
                // Bếp chưa bắt đầu → tăng trực tiếp Batch hiện tại
                $newQuantity = $editableBatchItem->quantity + 1;

                DB::table('order_items')
                    ->where('id', $editableBatchItem->id)
                    ->update([
                        'quantity' => $newQuantity,
                        'line_total' => $editableBatchItem->unit_price_snapshot * $newQuantity,
                        'updated_at' => now(),
                    ]);

            } else {

                /*
                |--------------------------------------------------------------------------
                | 3. Không có pending và Batch cũ không sửa được
                |--------------------------------------------------------------------------
                | Tạo món mới để chờ Batch tiếp theo.
                */
                DB::table('order_items')->insert([
                    'order_id' => $order->id,
                    'batch_id' => null,
                    'menu_item_id' => $menuItem->id,
                    'variant_id' => null,
                    'item_name_snapshot' => $menuItem->name,
                    'variant_name_snapshot' => null,
                    'unit_price_snapshot' => $menuItem->base_price,
                    'quantity' => 1,
                    'line_total' => $menuItem->base_price,
                    'status' => 'pending',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        // Tính lại tổng tiền toàn Order
        $subtotal = DB::table('order_items')
            ->where('order_id', $order->id)
            ->where('status', '!=', 'cancelled')
            ->sum('line_total');

        DB::table('orders')
            ->where('id', $order->id)
            ->update([
                'subtotal' => $subtotal,
                'total_amount' => $subtotal,
                'updated_at' => now(),
            ]);
    });

    return $this->backToOrder($order);
}

public function decreaseItem($orderId, $orderItemId)
{
    // Lấy Order hiện tại
    $order = DB::table('orders')
        ->where('id', $orderId)
        ->whereNotIn('status', ['completed', 'cancelled'])
        ->first();

    abort_if(!$order, 404);

    // Lấy món + trạng thái của món bên bếp
    $orderItem = DB::table('order_items')
        ->leftJoin(
            'kitchen_ticket_items',
            'order_items.id',
            '=',
            'kitchen_ticket_items.order_item_id'
        )
        ->leftJoin(
    'menu_items',
    'order_items.menu_item_id',
    '=',
    'menu_items.id'
)
        ->where('order_items.id', $orderItemId)
        ->where('order_items.order_id', $orderId)
        ->select(
    'order_items.*',
    'kitchen_ticket_items.id as kitchen_item_id',
    'kitchen_ticket_items.status as kitchen_status',
    'menu_items.item_type'
)
        ->first();

    abort_if(!$orderItem, 404);
    $isReadyMade = in_array(
    $orderItem->item_type,
    [
        ItemType::DRINK->value,
        ItemType::SIDE->value,
    ],
    true
);

    // Món được phép sửa khi:
    // 1. Chưa gửi bếp
    // 2. Đã gửi nhưng bếp vẫn chưa bắt đầu làm
    $canEdit =
    $orderItem->status === 'pending'
    ||
    $isReadyMade
    ||
    (
        $orderItem->status === 'sent'
        && $orderItem->kitchen_status === 'new'
    );

    abort_if(!$canEdit, 403, 'Món đã được bếp bắt đầu làm, không thể giảm số lượng.');

    DB::transaction(function () use ($order, $orderItem, $isReadyMade) {

        if ($orderItem->quantity > 1) {

            // Giảm số lượng
            $newQuantity = $orderItem->quantity - 1;

            DB::table('order_items')
                ->where('id', $orderItem->id)
                ->update([
                    'quantity' => $newQuantity,
                    'line_total' => $orderItem->unit_price_snapshot * $newQuantity,
                    'updated_at' => now(),
                ]);

        } else {

            // Nếu món chưa gửi bếp → xóa luôn
            if ($orderItem->status === 'pending') {

                DB::table('order_items')
                    ->where('id', $orderItem->id)
                    ->delete();

            } else {

    $cancelReason = $isReadyMade
        ? 'Khách trả hoặc hủy món có sẵn'
        : 'Hủy trước khi bếp bắt đầu làm';

    DB::table('order_items')
        ->where('id', $orderItem->id)
        ->update([
            'status' => 'cancelled',
            'cancelled_reason' => $cancelReason,
            'cancelled_at' => now(),
            'updated_at' => now(),
        ]);

    if ($orderItem->kitchen_item_id) {
        DB::table('kitchen_ticket_items')
            ->where('id', $orderItem->kitchen_item_id)
            ->update([
                'status' => 'cancelled',
                'updated_at' => now(),
            ]);
    }
}
        }

        // Tính lại tổng tiền Order
        $subtotal = DB::table('order_items')
            ->where('order_id', $order->id)
            ->where('status', '!=', 'cancelled')
            ->sum('line_total');

        DB::table('orders')
            ->where('id', $order->id)
            ->update([
                'subtotal' => $subtotal,
                'total_amount' => $subtotal,
                'updated_at' => now(),
            ]);
    });

    return $this->backToOrder($order);
}

public function updateItemNote($orderId, $orderItemId)
{
    $order = DB::table('orders')
        ->where('id', $orderId)
        ->whereNotIn('status', ['completed', 'cancelled'])
        ->first();

    abort_if(!$order, 404);

    $orderItem = DB::table('order_items')
    ->leftJoin(
        'kitchen_ticket_items',
        'order_items.id',
        '=',
        'kitchen_ticket_items.order_item_id'
    )
    ->leftJoin(
        'menu_items',
        'order_items.menu_item_id',
        '=',
        'menu_items.id'
    )
    ->where('order_items.id', $orderItemId)
    ->where('order_items.order_id', $orderId)
    ->select(
        'order_items.*',
        'kitchen_ticket_items.status as kitchen_status',
        'menu_items.item_type'
    )
    ->first();

abort_if(!$orderItem, 404);
$isReadyMade = in_array(
    $orderItem->item_type,
    [
        ItemType::DRINK->value,
        ItemType::SIDE->value,
    ],
    true
);

$canEdit =
    $orderItem->status === 'pending'
    ||
    $isReadyMade
    ||
    (
        $orderItem->status === 'sent'
        && $orderItem->kitchen_status === 'new'
    );

abort_if(
    !$canEdit,
    403,
    'Món đã được bếp bắt đầu chế biến, không thể sửa ghi chú.'
);

    DB::table('order_items')
        ->where('id', $orderItemId)
        ->update([
            'note' => request('note'),
            'updated_at' => now(),
        ]);

    return $this->backToOrder($order);
}

public function sendToKitchen($orderId)
{
    /*
    |--------------------------------------------------------------------------
    | Lấy Order hiện tại
    |--------------------------------------------------------------------------
    */
    $order = DB::table('orders')
        ->where('id', $orderId)
        ->whereNotIn('status', ['completed', 'cancelled'])
        ->first();

    abort_if(!$order, 404);


    /*
    |--------------------------------------------------------------------------
    | Chỉ lấy những món pending chưa thuộc Batch
    |--------------------------------------------------------------------------
    */
    $pendingItems = DB::table('order_items')
        ->where('order_id', $orderId)
        ->where('status', 'pending')
        ->whereNull('batch_id')
        ->get();


    if ($pendingItems->isEmpty()) {
        return $this->backToOrder($order)
            ->with('error', 'Không có món mới để gửi bếp.');
    }


    DB::transaction(function () use ($order, $pendingItems) {

        /*
        |--------------------------------------------------------------------------
        | Tìm số Batch tiếp theo
        |--------------------------------------------------------------------------
        */
        $lastBatchNo = OrderBatch::query()
            ->where('order_id', $order->id)
            ->max('batch_no');

        $batchNo = ($lastBatchNo ?? 0) + 1;


        /*
        |--------------------------------------------------------------------------
        | Tạo Batch mới
        |--------------------------------------------------------------------------
        |
        | Chưa đánh dấu SENT ở đây.
        | KitchenTicketDispatcher sẽ làm việc đó sau.
        |
        */
        $batch = OrderBatch::query()->create([
            'order_id' => $order->id,
            'batch_no' => $batchNo,
            'serve_mode' => 'as_ready',
            'status' => 'open',
            'sent_at' => null,
            'released_by' => auth()->id(),
        ]);


        /*
        |--------------------------------------------------------------------------
        | Gắn các món pending vào Batch
        |--------------------------------------------------------------------------
        |
        | Vẫn giữ status = pending.
        | Dispatcher sẽ tự chuyển:
        |
        | pending → sent
        | hoặc pending → preparing với món có sẵn
        |
        */
        DB::table('order_items')
            ->whereIn(
                'id',
                $pendingItems->pluck('id')->all()
            )
            ->update([
                'batch_id' => $batch->id,
                'updated_at' => now(),
            ]);


        /*
        |--------------------------------------------------------------------------
        | Gửi Batch sang Module Bếp
        |--------------------------------------------------------------------------
        */
        app(KitchenTicketDispatcher::class)
            ->sendBatch(
                $batch,
                auth()->user()
            );
    });


    return $this->backToOrder($order);
}

public function updateKitchen($orderId)
{
    $order = DB::table('orders')
        ->where('id', $orderId)
        ->whereNotIn('status', ['completed', 'cancelled'])
        ->first();

    abort_if(!$order, 404);

   $changedItems = DB::table('order_items')
    ->join(
        'kitchen_ticket_items',
        'order_items.id',
        '=',
        'kitchen_ticket_items.order_item_id'
    )
    ->join(
        'menu_items',
        'order_items.menu_item_id',
        '=',
        'menu_items.id'
    )
    ->where('order_items.order_id', $orderId)
    ->where('order_items.status', '!=', 'cancelled')
    ->whereColumn(
        'order_items.updated_at',
        '>',
        'kitchen_ticket_items.updated_at'
    )
    ->where(function ($query) {
        $query
            ->whereIn('menu_items.item_type', [
                ItemType::DRINK->value,
                ItemType::SIDE->value,
            ])
            ->orWhere(function ($query) {
                $query
                    ->where('order_items.status', 'sent')
                    ->where('kitchen_ticket_items.status', 'new');
            });
    })
    ->select(
        'kitchen_ticket_items.id as kitchen_item_id',
        'order_items.quantity as order_quantity' // MOD04: số lượng mới để báo bếp
    )
    ->get();

    foreach ($changedItems as $item) {

        DB::table('kitchen_ticket_items')
            ->where('id', $item->kitchen_item_id)
            ->update([
                'updated_at' => now(),
                // MOD04: chỉ khi bấm "Cập nhật bếp" thì bếp và thanh toán mới nhận số lượng mới.
                'sent_quantity' => $item->order_quantity,
            ]);
    }

    return $this->backToOrder($order);
}

/*
|--------------------------------------------------------------------------
| ĐƠN MANG VỀ
|--------------------------------------------------------------------------
| Khách mua mang đi, không ngồi bàn: order không gắn phiên (session_id = NULL),
| channel = takeaway. Dùng chung màn gọi món, bếp và thanh toán với đơn tại bàn.
| Luồng: tạo đơn → chọn món → gửi bếp → thanh toán → bếp làm xong → khách lấy món.
*/

/**
 * Quay về đúng màn gọi món: đơn tại bàn về màn của phiên, đơn mang về về màn của đơn.
 */
private function backToOrder(object $order): RedirectResponse
{
    return $order->session_id
        ? redirect()->route('orders.session', $order->session_id)
        : redirect()->route('orders.takeaway.show', $order->id);
}

/**
 * Số gọi khách của đơn mang về: 3 số cuối mã đơn, ví dụ MV-261126-007 → 007.
 */
public static function takeawayNumber(string $orderNo): string
{
    return (string) Str::afterLast($orderNo, '-');
}

public function createTakeaway(Request $request)
{
    $branchId = $this->currentBranchId($request, ConstantHelper::PERM_ORDER_CREATE);
    $validated = $request->validate([
        'customer_name' => ['nullable', 'string', 'max:150'],
        'customer_phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+ .-]*$/'],
        'note' => ['nullable', 'string', 'max:255'],
    ], [
        'customer_phone.regex' => 'Số điện thoại chỉ gồm chữ số.',
    ]);

    $orderId = DB::transaction(function () use ($branchId, $validated, $request): int {
        // Đánh số đơn mang về theo ngày trong chi nhánh: MV-yymmdd-001, 002...
        $prefix = 'MV-'.now()->format('ymd').'-';
        $lastOrderNo = DB::table('orders')
            ->where('branch_id', $branchId)
            ->where('order_no', 'like', $prefix.'%')
            ->lockForUpdate()
            ->orderByDesc('order_no')
            ->value('order_no');
        $sequence = $lastOrderNo ? ((int) Str::afterLast($lastOrderNo, '-')) + 1 : 1;

        return DB::table('orders')->insertGetId([
            'branch_id'       => $branchId,
            'session_id'      => null,
            'order_no'        => $prefix.str_pad((string) $sequence, 3, '0', STR_PAD_LEFT),
            'channel'         => OrderChannel::TAKEAWAY->value,
            'status'          => OrderStatus::DRAFT->value,
            'subtotal'        => 0,
            'discount_amount' => 0,
            'tax_amount'      => 0,
            'total_amount'    => 0,
            'customer_name'   => filled($validated['customer_name'] ?? null) ? trim($validated['customer_name']) : null,
            'customer_phone'  => filled($validated['customer_phone'] ?? null) ? trim($validated['customer_phone']) : null,
            'note'            => filled($validated['note'] ?? null) ? trim($validated['note']) : null,
            'created_by'      => $request->user()->getKey(),
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);
    });

    $url = route('orders.takeaway.show', $orderId);

    if ($request->expectsJson()) {
        return response()->json([
            'success' => true,
            'message' => 'Đã tạo đơn mang về.',
            'data' => ['id' => $orderId, 'url' => $url],
        ], 201);
    }

    return redirect($url);
}

public function showTakeaway(Request $request, $orderId)
{
    $order = $this->findTakeaway($request, $orderId, ConstantHelper::PERM_ORDER_VIEW);
    $takeaway = $this->takeawayState($order);

    // Đơn đã xong hoặc đã hủy thì chỉ xem lại, không cho thêm món.
    $menuItems = $takeaway['is_closed']
        ? collect()
        : DB::table('menu_items')
            ->where('is_active', 1)
            ->orderBy('category_id')
            ->orderBy('name')
            ->get();

    $orderItems = DB::table('order_items')
        ->leftJoin('kitchen_ticket_items', 'order_items.id', '=', 'kitchen_ticket_items.order_item_id')
        ->leftJoin('menu_items', 'order_items.menu_item_id', '=', 'menu_items.id')
        ->where('order_items.order_id', $order->id)
        ->where('order_items.status', '!=', 'cancelled')
        ->select(
            'order_items.*',
            'kitchen_ticket_items.status as kitchen_status',
            'kitchen_ticket_items.updated_at as kitchen_updated_at',
            'menu_items.item_type'
        )
        ->orderBy('order_items.id')
        ->get();

    $session = null;
    $pageLabel = 'Mang về #'.$takeaway['number'];
    $cancelPlan = $this->orderCancelPlan($order);
    $canCancelOrder = $cancelPlan['error'] === null;
    $cancelWholeOrder = $canCancelOrder && $cancelPlan['whole_order'];

    return view('orders.session', compact(
        'session',
        'menuItems',
        'order',
        'orderItems',
        'pageLabel',
        'takeaway',
        'canCancelOrder',
        'cancelWholeOrder'
    ));
}

/**
 * Phiếu số cho khách mang về: in khi thu đủ tiền (tự bật hộp in với ?auto=1) hoặc in lại từ màn gọi món.
 * Khách giữ phiếu, nhân viên gọi số và đối chiếu số trên phiếu khi giao món.
 */
public function takeawaySlip(Request $request, $orderId)
{
    $orderRow = $this->findTakeaway($request, $orderId, ConstantHelper::PERM_ORDER_VIEW);
    $order = \App\Models\Order::query()->with('branch')->findOrFail($orderRow->id);
    $summary = app(\App\Services\Payment\OrderPaymentService::class)->summary($order);
    $phone = preg_replace('/\D+/', '', (string) $order->customer_phone);

    return view('orders.takeaway-slip', [
        'order' => $order,
        'number' => self::takeawayNumber($order->order_no),
        'items' => $summary['items'],
        'summary' => $summary,
        // Chỉ in 3 số cuối điện thoại để đối chiếu, không lộ cả số của khách trên phiếu.
        'maskedPhone' => $phone !== '' ? '•••'.substr($phone, -3) : null,
        'autoPrint' => $request->boolean('auto'),
    ]);
}

/**
 * Hủy đơn mang về tạo nhầm, hoặc khách bỏ đi khi chưa gửi bếp và chưa trả tiền.
 */
public function cancelTakeaway(Request $request, $orderId)
{
    $order = $this->findTakeaway($request, $orderId, ConstantHelper::PERM_ORDER_UPDATE);
    $state = $this->takeawayState($order);

    if (! $state['can_cancel']) {
        return $this->backToOrder($order)->with('error', 'Đơn đã gửi bếp hoặc đã thu tiền nên không hủy được.');
    }

    DB::transaction(function () use ($order, $request): void {
        DB::table('order_items')
            ->where('order_id', $order->id)
            ->where('status', OrderItemStatus::PENDING->value)
            ->update([
                'status' => OrderItemStatus::CANCELLED->value,
                'cancelled_reason' => 'Hủy đơn mang về',
                'cancelled_at' => now(),
                'updated_at' => now(),
            ]);

        DB::table('orders')->where('id', $order->id)->update([
            'status' => OrderStatus::CANCELLED->value,
            'cancelled_by' => $request->user()->getKey(),
            'cancel_reason' => 'Hủy đơn mang về',
            'cancelled_at' => now(),
            'updated_at' => now(),
        ]);
    });

    return redirect()
        ->route('tables.index')
        ->with('success', 'Đã hủy đơn mang về #'.$state['number'].'.');
}

/**
 * Nút "Hủy order" / "Hủy món chưa ra" trên màn gọi món. Không bao giờ hủy món khách đã trả tiền.
 * - Chưa thu tiền, chưa có món ra cho khách: hủy cả order, phiếu bếp biến mất khỏi màn bếp và màn phục vụ.
 * - Đã có món ra cho khách, hoặc đã thu tiền một phần rồi gọi thêm: chỉ hủy các món chưa ra thuộc phần chưa trả.
 */
public function cancelOrder(Request $request, $orderId)
{
    $order = DB::table('orders')->where('id', $orderId)->first();
    abort_if(! $order, 404);

    $result = DB::transaction(function () use ($order, $request): array {
        // Khóa order để không ai thanh toán / phục vụ cùng lúc với lúc hủy.
        $lockedOrder = DB::table('orders')->where('id', $order->id)->lockForUpdate()->first();
        $plan = $this->orderCancelPlan($lockedOrder);

        if ($plan['error'] !== null) {
            return ['error' => $plan['error']];
        }

        $userId = (int) $request->user()->getKey();
        $reason = $plan['whole_order'] ? 'Hủy order' : 'Hủy món chưa ra';

        // Cập nhật qua model để Observer tự hoàn kho cho món đã trừ kho (nước, quẩy...).
        foreach ($plan['items'] as $item) {
            $item->update([
                'status' => OrderItemStatus::CANCELLED,
                'cancelled_reason' => $reason,
                'cancelled_by' => $userId,
                'cancelled_at' => now(),
            ]);
        }

        DB::table('kitchen_ticket_items')
            ->whereIn('order_item_id', $plan['items']->pluck('id'))
            ->where('status', '!=', TicketItemStatus::CANCELLED->value)
            ->update(['status' => TicketItemStatus::CANCELLED->value, 'updated_at' => now()]);

        $this->syncTicketsAfterCancel((int) $order->id, $userId);
        $this->syncBatchesAfterCancel((int) $order->id);

        if ($plan['whole_order']) {
            DB::table('orders')->where('id', $order->id)->update([
                'status' => OrderStatus::CANCELLED->value,
                'cancelled_by' => $userId,
                'cancel_reason' => $reason,
                'cancelled_at' => now(),
                'updated_at' => now(),
            ]);

            return ['whole_order' => true, 'message' => 'Đã hủy order '.$order->order_no.'.'];
        }

        // Còn lại món đã phục vụ / đã trả tiền: tính lại tiền, order tiếp tục như bình thường.
        $remainingStatuses = DB::table('order_items')
            ->where('order_id', $order->id)
            ->where('status', '!=', OrderItemStatus::CANCELLED->value)
            ->pluck('status');
        $allServed = $remainingStatuses->isNotEmpty()
            && $remainingStatuses->every(fn ($status) => $status === OrderItemStatus::SERVED->value);
        $subtotal = DB::table('order_items')
            ->where('order_id', $order->id)
            ->where('status', '!=', OrderItemStatus::CANCELLED->value)
            ->sum('line_total');

        DB::table('orders')->where('id', $order->id)->update([
            'subtotal' => $subtotal,
            'total_amount' => $subtotal,
            'status' => $allServed && in_array($lockedOrder->status, [OrderStatus::SENT->value, OrderStatus::IN_PROGRESS->value], true)
                ? OrderStatus::SERVED->value
                : $lockedOrder->status,
            'updated_at' => now(),
        ]);

        $names = $plan['items']->pluck('item_name_snapshot')->join(', ');

        return ['whole_order' => false, 'message' => 'Đã hủy món chưa ra: '.$names.'.'];
    });

    if (isset($result['error'])) {
        return $this->backToOrder($order)->with('error', $result['error']);
    }

    if ($result['whole_order']) {
        // Bàn vẫn giữ phiên để khách gọi lại order mới; đơn mang về thì quay về sơ đồ bàn.
        return ($order->session_id
                ? redirect()->route('orders.session', $order->session_id)
                : redirect()->route('tables.index'))
            ->with('success', $result['message']);
    }

    // Đơn mang về: hủy xong mà món còn lại đã giao và đã trả đủ thì đơn hoàn tất luôn.
    app(TakeawayCompletion::class)->completeIfDone(Order::query()->findOrFail($order->id), $request->user());

    return $this->backToOrder($order)->with('success', $result['message']);
}

/**
 * Tính trước sẽ hủy những món nào.
 *
 * @return array{error: string|null, whole_order: bool, items: \Illuminate\Support\Collection<int, OrderItem>}
 */
private function orderCancelPlan(?object $order): array
{
    $blocked = fn (string $error): array => ['error' => $error, 'whole_order' => false, 'items' => collect()];

    if (! $order) {
        return $blocked('Không tìm thấy order.');
    }

    if (in_array($order->status, [OrderStatus::COMPLETED->value, OrderStatus::CANCELLED->value], true)) {
        return $blocked('Order đã hoàn tất hoặc đã hủy.');
    }

    if (DB::table('payments')->where('order_id', $order->id)->where('status', PaymentStatus::PENDING->value)->exists()) {
        return $blocked('Order đang chờ khách quét QR. Hủy mã QR trước rồi mới hủy món.');
    }

    // Món chưa ra cho khách, món gọi sau cùng đứng trước.
    $unservedItems = OrderItem::query()
        ->where('order_id', $order->id)
        ->whereNotIn('status', [OrderItemStatus::CANCELLED->value, OrderItemStatus::SERVED->value])
        ->orderByDesc('id')
        ->get();
    $hasServedItem = DB::table('order_items')
        ->where('order_id', $order->id)
        ->where('status', OrderItemStatus::SERVED->value)
        ->exists();
    $summary = app(\App\Services\Payment\OrderPaymentService::class)->summary(Order::query()->findOrFail($order->id));

    if ($summary['paid'] === 0) {
        if (! $hasServedItem) {
            return ['error' => null, 'whole_order' => true, 'items' => $unservedItems];
        }

        return $unservedItems->isEmpty()
            ? $blocked('Các món đều đã mang ra cho khách, không còn món nào để hủy.')
            : ['error' => null, 'whole_order' => false, 'items' => $unservedItems];
    }

    // Đã thu tiền: chỉ hủy trong phần chưa trả, đi từ món gọi sau cùng; gặp món đã nằm trong phần đã trả thì dừng.
    $unpaid = $summary['remaining'];
    $payableTotals = $summary['items']->pluck('payable_total', 'id');
    $items = collect();

    foreach ($unservedItems as $item) {
        // Món chưa gửi bếp chưa tính vào tiền phải trả nên hủy thoải mái.
        $cost = $item->status === OrderItemStatus::PENDING ? 0 : (int) ($payableTotals[$item->id] ?? 0);

        if ($cost > $unpaid) {
            break;
        }

        $unpaid -= $cost;
        $items->push($item);
    }

    return $items->isEmpty()
        ? $blocked('Các món chưa ra đều đã được thanh toán nên không hủy được.')
        : ['error' => null, 'whole_order' => false, 'items' => $items];
}

/**
 * Phiếu bếp hủy hết món thì đóng lại; phiếu còn món (đã phục vụ) thì tính lại trạng thái theo món còn lại.
 */
private function syncTicketsAfterCancel(int $orderId, int $userId): void
{
    $tickets = DB::table('kitchen_tickets')
        ->where('order_id', $orderId)
        ->whereIn('status', [TicketStatus::NEW->value, TicketStatus::PREPARING->value, TicketStatus::READY->value])
        ->get();

    foreach ($tickets as $ticket) {
        $statuses = DB::table('kitchen_ticket_items')
            ->where('ticket_id', $ticket->id)
            ->where('status', '!=', TicketItemStatus::CANCELLED->value)
            ->pluck('status');

        $status = match (true) {
            $statuses->isEmpty() => TicketStatus::CANCELLED->value,
            $statuses->every(fn ($s) => $s === TicketItemStatus::READY->value) => TicketStatus::READY->value,
            $statuses->contains(fn ($s) => in_array($s, [TicketItemStatus::PREPARING->value, TicketItemStatus::READY->value], true)) => TicketStatus::PREPARING->value,
            default => TicketStatus::NEW->value,
        };

        DB::table('kitchen_tickets')->where('id', $ticket->id)->update([
            'status' => $status,
            'ready_at' => $status === TicketStatus::READY->value ? ($ticket->ready_at ?? now()) : $ticket->ready_at,
            'updated_by' => $userId,
            'updated_at' => now(),
        ]);
    }
}

/**
 * Đợt gọi món hủy hết món thì hủy; còn lại toàn món đã phục vụ thì coi như đã phục vụ.
 */
private function syncBatchesAfterCancel(int $orderId): void
{
    $batches = DB::table('order_batches')
        ->where('order_id', $orderId)
        ->whereNotIn('status', [BatchStatus::SERVED->value, BatchStatus::CANCELLED->value])
        ->get();

    foreach ($batches as $batch) {
        $statuses = DB::table('order_items')
            ->where('batch_id', $batch->id)
            ->where('status', '!=', OrderItemStatus::CANCELLED->value)
            ->pluck('status');

        $update = $statuses->isEmpty()
            ? ['status' => BatchStatus::CANCELLED->value]
            : ($statuses->every(fn ($s) => $s === OrderItemStatus::SERVED->value)
                ? ['status' => BatchStatus::SERVED->value, 'served_at' => now()]
                : null);

        if ($update !== null) {
            DB::table('order_batches')->where('id', $batch->id)->update($update + ['updated_at' => now()]);
        }
    }
}

private function findTakeaway(Request $request, $orderId, string $permission): object
{
    $order = DB::table('orders')
        ->where('id', $orderId)
        ->where('channel', OrderChannel::TAKEAWAY->value)
        ->whereNull('session_id')
        ->first();

    abort_if(! $order, 404);

    $user = $request->user();
    abort_unless($user instanceof User, 401);
    $this->branchAccess->authorizeBranch($user, (int) $order->branch_id, [$permission]);

    return $order;
}

/**
 * Trạng thái để màn gọi món hiện số đơn và nút "Hủy đơn".
 *
 * @return array{number: string, can_cancel: bool, is_closed: bool}
 */
private function takeawayState(object $order): array
{
    $statuses = DB::table('order_items')
        ->where('order_id', $order->id)
        ->where('status', '!=', OrderItemStatus::CANCELLED->value)
        ->pluck('status');
    $paid = (int) DB::table('payments')->where('order_id', $order->id)->where('status', 'success')->sum('amount');
    $isClosed = in_array($order->status, [OrderStatus::COMPLETED->value, OrderStatus::CANCELLED->value], true);

    return [
        'number' => self::takeawayNumber($order->order_no),
        'can_cancel' => ! $isClosed && $paid === 0 && $statuses->every(fn ($status) => $status === OrderItemStatus::PENDING->value),
        'is_closed' => $isClosed,
    ];
}

}
