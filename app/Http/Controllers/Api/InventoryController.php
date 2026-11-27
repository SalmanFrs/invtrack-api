<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Inventory;
use App\Models\StockMutation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryController extends Controller
{
    /**
     * List stock levels per warehouse (supports warehouse_id and low_stock filters).
     */
    public function index(Request $request)
    {
        $request->validate([
            'warehouse_id' => 'nullable|integer|exists:warehouses,id',
            'low_stock'    => 'nullable|boolean',
        ]);
        
        $user = $request->user();
        $query = Inventory::with(['warehouse', 'product.category']);

        // Non-super_admin users can only view stock in their assigned warehouse
        if (! $user->hasRole('super_admin')) {
            $query->where('warehouse_id', $user->warehouse_id);
        } elseif ($request->filled('warehouse_id')) {
            $query->where('warehouse_id', $request->warehouse_id);
        }

        // Filter low stock items (quantity <= min_stock)
        if ($request->boolean('low_stock')) {
            $query->whereColumn('quantity', '<=', 'min_stock');
        }

        return response()->json($query->paginate(15));
    }

    /**
     * Record a stock mutation: inbound, outbound, or adjustment (stocktake).
     */
    public function mutate(Request $request)
    {
        $validated = $request->validate([
            'warehouse_id' => 'required|exists:warehouses,id',
            'product_id'   => 'required|exists:products,id',
            'type'         => 'required|in:inbound,outbound,adjustment',
            'quantity'     => 'required|integer|min:1',
            'reference_no' => 'nullable|string|max:50',
            'notes'        => 'nullable|string',
        ]);

        $user = $request->user();

        // Ensure non-super_admin users can only mutate stock in their assigned warehouse
        if (! $user->hasRole('super_admin') && $user->warehouse_id !== (int) $validated['warehouse_id']) {
            return response()->json([
                'message' => 'You do not have permission to modify stock in this warehouse.',
            ], 403);
        }

        $result = DB::transaction(function () use ($validated, $user) {
            // Lock the inventory row to prevent concurrent transaction race conditions
            $inventory = Inventory::where('warehouse_id', $validated['warehouse_id'])
                ->where('product_id', $validated['product_id'])
                ->lockForUpdate()
                ->first();

            if (! $inventory) {
                $inventory = Inventory::create([
                    'warehouse_id' => $validated['warehouse_id'],
                    'product_id'   => $validated['product_id'],
                    'quantity'     => 0,
                    'min_stock'    => 10,
                ]);
            }

            $stockBefore = $inventory->quantity;

            if ($validated['type'] === 'inbound') {
                $qtyChange = $validated['quantity'];
                $stockAfter = $stockBefore + $qtyChange;
            } elseif ($validated['type'] === 'outbound') {
                if ($stockBefore < $validated['quantity']) {
                    throw ValidationException::withMessages([
                        'quantity' => ["Insufficient stock. Current stock: {$stockBefore}."],
                    ]);
                }
                $qtyChange = -$validated['quantity'];
                $stockAfter = $stockBefore - $validated['quantity'];
            } else {
                // adjustment: quantity is provided as the physical stocktake count
                $stockAfter = $validated['quantity'];
                $qtyChange = $stockAfter - $stockBefore;
            }

            $inventory->update(['quantity' => $stockAfter]);

            $mutation = StockMutation::create([
                'warehouse_id' => $validated['warehouse_id'],
                'product_id'   => $validated['product_id'],
                'user_id'      => $user->id,
                'type'         => $validated['type'],
                'qty_change'   => $qtyChange,
                'stock_before' => $stockBefore,
                'stock_after'  => $stockAfter,
                'reference_no' => $validated['reference_no'] ?? null,
                'notes'        => $validated['notes'] ?? null,
            ]);

            return [
                'inventory' => $inventory->load(['warehouse', 'product']),
                'mutation'  => $mutation,
            ];
        });

        return response()->json([
            'message' => 'Stock mutation recorded successfully',
            'data'    => $result,
        ], 201);
    }
}