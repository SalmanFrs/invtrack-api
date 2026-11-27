<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Inventory;
use App\Models\StockMutation;
use App\Models\StockTransfer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StockTransferController extends Controller
{
    /**
     * List inter-warehouse stock transfers.
     */
    public function index(Request $request)
    {
        $request->validate([
            'status' => 'nullable|in:requested,in_transit,received,rejected',
        ]);

        $user = $request->user();
        $query = StockTransfer::with([
            'fromWarehouse:id,code,name',
            'toWarehouse:id,code,name',
            'requester:id,name',
            'approver:id,name',
            'items.product:id,sku,name,unit',
        ]);

        if (! $user->hasRole('super_admin')) {
            $query->where(function ($q) use ($user) {
                $q->where('from_warehouse_id', $user->warehouse_id)
                  ->orWhere('to_warehouse_id', $user->warehouse_id);
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        return response()->json($query->latest()->paginate(15));
    }

    /**
     * Get details of a single stock transfer.
     */
    public function show(Request $request, StockTransfer $stockTransfer)
    {
        $user = $request->user();

        if (! $user->hasRole('super_admin')
            && $stockTransfer->from_warehouse_id !== $user->warehouse_id
            && $stockTransfer->to_warehouse_id !== $user->warehouse_id
        ) {
            return response()->json(['message' => 'You do not have access to this transfer.'], 403);
        }

        return response()->json([
            'data' => $stockTransfer->load([
                'fromWarehouse', 'toWarehouse', 'requester:id,name', 'approver:id,name', 'items.product',
            ]),
        ]);
    }

    /**
     * Create a new stock transfer request (status: requested).
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'from_warehouse_id'  => 'required|exists:warehouses,id',
            'to_warehouse_id'    => 'required|exists:warehouses,id|different:from_warehouse_id',
            'notes'              => 'nullable|string',
            'items'              => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id|distinct',
            'items.*.quantity'   => 'required|integer|min:1',
        ]);

        $user = $request->user();

        if (! $user->hasRole('super_admin')
            && $user->warehouse_id !== (int) $validated['from_warehouse_id']
            && $user->warehouse_id !== (int) $validated['to_warehouse_id']
        ) {
            return response()->json([
                'message' => 'You can only create transfers involving your assigned warehouse.',
            ], 403);
        }

        $transfer = DB::transaction(function () use ($validated, $user) {
            $transfer = StockTransfer::create([
                'transfer_number'   => 'TRF-' . now()->format('Ymd') . '-' . strtoupper(Str::random(4)),
                'from_warehouse_id' => $validated['from_warehouse_id'],
                'to_warehouse_id'   => $validated['to_warehouse_id'],
                'requested_by'      => $user->id,
                'status'            => 'requested',
                'notes'             => $validated['notes'] ?? null,
            ]);

            foreach ($validated['items'] as $item) {
                $transfer->items()->create([
                    'product_id' => $item['product_id'],
                    'quantity'   => $item['quantity'],
                ]);
            }

            return $transfer->load(['fromWarehouse', 'toWarehouse', 'items.product']);
        });

        return response()->json([
            'message' => 'Transfer request created successfully',
            'data'    => $transfer,
        ], 201);
    }

    /**
     * Approve and dispatch items (requested -> in_transit). Deducts stock from the source warehouse.
     */
    public function approve(Request $request, StockTransfer $stockTransfer)
    {
        if ($stockTransfer->status !== 'requested') {
            return response()->json([
                'message' => "Transfer cannot be approved because its current status is {$stockTransfer->status}.",
            ], 422);
        }

        $user = $request->user();

        if (! $user->hasRole('super_admin') && $user->warehouse_id !== $stockTransfer->from_warehouse_id) {
            return response()->json([
                'message' => 'Only a Super Admin or the source Warehouse Lead can approve this transfer.',
            ], 403);
        }

        $transfer = DB::transaction(function () use ($stockTransfer, $user) {
            $stockTransfer->load('items.product');

            foreach ($stockTransfer->items as $item) {
                $inventory = Inventory::where('warehouse_id', $stockTransfer->from_warehouse_id)
                    ->where('product_id', $item->product_id)
                    ->lockForUpdate()
                    ->first();

                $stockBefore = $inventory ? $inventory->quantity : 0;

                if ($stockBefore < $item->quantity) {
                    throw ValidationException::withMessages([
                        'items' => ["Insufficient stock for {$item->product->name} in source warehouse (available: {$stockBefore}, requested: {$item->quantity})."],
                    ]);
                }

                $stockAfter = $stockBefore - $item->quantity;
                $inventory->update(['quantity' => $stockAfter]);

                StockMutation::create([
                    'warehouse_id' => $stockTransfer->from_warehouse_id,
                    'product_id'   => $item->product_id,
                    'user_id'      => $user->id,
                    'type'         => 'transfer_out',
                    'qty_change'   => -$item->quantity,
                    'stock_before' => $stockBefore,
                    'stock_after'  => $stockAfter,
                    'reference_no' => $stockTransfer->transfer_number,
                    'notes'        => 'Inter-warehouse transfer dispatch',
                ]);
            }

            $stockTransfer->update([
                'status'      => 'in_transit',
                'approved_by' => $user->id,
            ]);

            return $stockTransfer->fresh(['fromWarehouse', 'toWarehouse', 'items.product']);
        });

        return response()->json([
            'message' => 'Transfer approved and items are now in transit',
            'data'    => $transfer,
        ]);
    }

    /**
     * Receive items at the destination warehouse (in_transit -> received). Adds stock to the destination warehouse.
     */
    public function receive(Request $request, StockTransfer $stockTransfer)
    {
        if ($stockTransfer->status !== 'in_transit') {
            return response()->json([
                'message' => "Transfer can only be received when status is in_transit (current status: {$stockTransfer->status}).",
            ], 422);
        }

        $user = $request->user();

        if (! $user->hasRole('super_admin') && $user->warehouse_id !== $stockTransfer->to_warehouse_id) {
            return response()->json([
                'message' => 'Only a Super Admin or the destination warehouse team can receive this transfer.',
            ], 403);
        }

        $transfer = DB::transaction(function () use ($stockTransfer, $user) {
            $stockTransfer->load('items');

            foreach ($stockTransfer->items as $item) {
                $inventory = Inventory::where('warehouse_id', $stockTransfer->to_warehouse_id)
                    ->where('product_id', $item->product_id)
                    ->lockForUpdate()
                    ->first();

                if (! $inventory) {
                    $inventory = Inventory::create([
                        'warehouse_id' => $stockTransfer->to_warehouse_id,
                        'product_id'   => $item->product_id,
                        'quantity'     => 0,
                        'min_stock'    => 10,
                    ]);
                }

                $stockBefore = $inventory->quantity;
                $stockAfter  = $stockBefore + $item->quantity;

                $inventory->update(['quantity' => $stockAfter]);

                StockMutation::create([
                    'warehouse_id' => $stockTransfer->to_warehouse_id,
                    'product_id'   => $item->product_id,
                    'user_id'      => $user->id,
                    'type'         => 'transfer_in',
                    'qty_change'   => $item->quantity,
                    'stock_before' => $stockBefore,
                    'stock_after'  => $stockAfter,
                    'reference_no' => $stockTransfer->transfer_number,
                    'notes'        => 'Inter-warehouse transfer receipt',
                ]);
            }

            $stockTransfer->update(['status' => 'received']);

            return $stockTransfer->fresh(['fromWarehouse', 'toWarehouse', 'items.product']);
        });

        return response()->json([
            'message' => 'Items received and destination warehouse stock updated successfully',
            'data'    => $transfer,
        ]);
    }

    /**
     * Reject a stock transfer request (requested -> rejected).
     */
    public function reject(Request $request, StockTransfer $stockTransfer)
    {
        if ($stockTransfer->status !== 'requested') {
            return response()->json([
                'message' => 'Transfer can only be rejected while in requested status.',
            ], 422);
        }

        $user = $request->user();

        if (! $user->hasRole('super_admin') && $user->warehouse_id !== $stockTransfer->from_warehouse_id) {
            return response()->json([
                'message' => 'Only a Super Admin or the source Warehouse Lead can reject this request.',
            ], 403);
        }

        $validated = $request->validate([
            'notes' => 'nullable|string',
        ]);

        $stockTransfer->update([
            'status'      => 'rejected',
            'approved_by' => $user->id,
            'notes'       => $validated['notes'] ?? $stockTransfer->notes,
        ]);

        return response()->json([
            'message' => 'Transfer request rejected',
            'data'    => $stockTransfer,
        ]);
    }
}