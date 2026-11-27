<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\StockMutation;
use App\Models\StockTransfer;
use App\Models\Warehouse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    /**
     * KPI summary and recent activity for the dashboard.
     */
    public function summary(Request $request)
    {
        $request->validate([
            'warehouse_id' => 'nullable|integer|exists:warehouses,id',
        ]);

        $user = $request->user();
        $isSuperAdmin = $user->hasRole('super_admin');

        // Determine warehouse filter based on user role
        $warehouseId = $isSuperAdmin
            ? $request->integer('warehouse_id') ?: null
            : $user->warehouse_id;

        // 1. Base Inventory query
        $inventoryQuery = Inventory::query()
            ->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId));

        $totalStockQuantity = (int) (clone $inventoryQuery)->sum('quantity');
        $lowStockCount = (clone $inventoryQuery)
            ->whereColumn('quantity', '<=', 'min_stock')
            ->count();

        // 2. Pending Transfers query (requested / in_transit)
        $pendingTransfersCount = StockTransfer::whereIn('status', ['requested', 'in_transit'])
            ->when($warehouseId, function ($q) use ($warehouseId) {
                $q->where(function ($sub) use ($warehouseId) {
                    $sub->where('from_warehouse_id', $warehouseId)
                        ->orWhere('to_warehouse_id', $warehouseId);
                });
            })
            ->count();

        // 3. Top 5 items with lowest stock
        $lowStockItems = Inventory::with(['warehouse:id,code,name', 'product:id,sku,name,unit'])
            ->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->whereColumn('quantity', '<=', 'min_stock')
            ->orderBy('quantity')
            ->limit(5)
            ->get();

        // 4. 5 most recent stock mutations
        $recentMutations = StockMutation::with([
                'warehouse:id,code,name',
                'product:id,sku,name,unit',
                'user:id,name',
            ])
            ->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->latest('created_at')
            ->limit(5)
            ->get();

        return response()->json([
            'data' => [
                'kpi' => [
                    'total_warehouses'        => $warehouseId ? 1 : Warehouse::where('is_active', true)->count(),
                    'total_products'          => Product::count(),
                    'total_stock_quantity'    => $totalStockQuantity,
                    'low_stock_count'         => $lowStockCount,
                    'pending_transfers_count' => $pendingTransfersCount,
                ],
                'low_stock_items'  => $lowStockItems,
                'recent_mutations' => $recentMutations,
            ],
        ]);
    }
}