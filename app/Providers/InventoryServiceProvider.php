<?php

declare(strict_types=1);

namespace App\Providers;

use App\Events\Inventory\OrderItemCancelled;
use App\Events\Kitchen\KitchenTicketItemStatusChanged;
use App\Listeners\Inventory\DeductStockWhenKitchenItemReady;
use App\Listeners\Inventory\ReturnStockWhenOrderItemCancelled;
use App\Models\OrderItem;
use App\Observers\OrderItemObserver;
use App\Repositories\Contracts\IngredientRepositoryInterface;
use App\Repositories\Contracts\PurchaseOrderRepositoryInterface;
use App\Repositories\Contracts\RecipeRepositoryInterface;
use App\Repositories\Contracts\StockAdjustmentRepositoryInterface;
use App\Repositories\Contracts\StockBatchRepositoryInterface;
use App\Repositories\Contracts\StockLevelRepositoryInterface;
use App\Repositories\Contracts\StockMovementRepositoryInterface;
use App\Repositories\Contracts\SupplierContractRepositoryInterface;
use App\Repositories\Contracts\SupplierDocumentRepositoryInterface;
use App\Repositories\Contracts\SupplierRepositoryInterface;
use App\Repositories\Eloquent\EloquentIngredientRepository;
use App\Repositories\Eloquent\EloquentPurchaseOrderRepository;
use App\Repositories\Eloquent\EloquentRecipeRepository;
use App\Repositories\Eloquent\EloquentStockAdjustmentRepository;
use App\Repositories\Eloquent\EloquentStockBatchRepository;
use App\Repositories\Eloquent\EloquentStockLevelRepository;
use App\Repositories\Eloquent\EloquentStockMovementRepository;
use App\Repositories\Eloquent\EloquentSupplierContractRepository;
use App\Repositories\Eloquent\EloquentSupplierDocumentRepository;
use App\Repositories\Eloquent\EloquentSupplierRepository;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class InventoryServiceProvider extends ServiceProvider
{
    /**
     * Đăng ký liên kết Repository Interfaces với Eloquent Implementations.
     */
    public function register(): void
    {
        $this->app->bind(
            StockMovementRepositoryInterface::class,
            EloquentStockMovementRepository::class
        );

        $this->app->bind(
            StockLevelRepositoryInterface::class,
            EloquentStockLevelRepository::class
        );

        $this->app->bind(
            RecipeRepositoryInterface::class,
            EloquentRecipeRepository::class
        );

        $this->app->bind(
            IngredientRepositoryInterface::class,
            EloquentIngredientRepository::class
        );

        $this->app->bind(
            SupplierRepositoryInterface::class,
            EloquentSupplierRepository::class
        );

        $this->app->bind(
            SupplierDocumentRepositoryInterface::class,
            EloquentSupplierDocumentRepository::class
        );

        $this->app->bind(
            SupplierContractRepositoryInterface::class,
            EloquentSupplierContractRepository::class
        );

        $this->app->bind(
            PurchaseOrderRepositoryInterface::class,
            EloquentPurchaseOrderRepository::class
        );

        $this->app->bind(
            StockAdjustmentRepositoryInterface::class,
            EloquentStockAdjustmentRepository::class
        );

        $this->app->bind(
            StockBatchRepositoryInterface::class,
            EloquentStockBatchRepository::class
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Đăng ký Event Listeners cho tự động trừ kho và hoàn kho (Task 6.1 & 6.2)
        Event::listen(
            KitchenTicketItemStatusChanged::class,
            DeductStockWhenKitchenItemReady::class
        );

        Event::listen(
            OrderItemCancelled::class,
            ReturnStockWhenOrderItemCancelled::class
        );

        // Đăng ký Observer trên OrderItem
        OrderItem::observe(OrderItemObserver::class);
    }
}
