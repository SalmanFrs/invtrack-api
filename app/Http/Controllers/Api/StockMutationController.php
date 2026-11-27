<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\StockMutation;
use Illuminate\Http\Request;

class StockMutationController extends Controller
{
    /**
     * List stock mutation history (audit trail).
     */
    public function index(Request $request)
    {
        $user = $request->user();
        $query = StockMutation::with(['warehouse', 'product', 'user:id,name,email']);

        if (! $user->hasRole('super_admin')) {
            $query->where('warehouse_id', $user->warehouse_id);
        } elseif ($request->filled('warehouse_id')) {
            $query->where('warehouse_id', $request->warehouse_id);
        }

        if ($request->filled('product_id')) {
            $query->where('product_id', $request->product_id);
        }

        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }

        return response()->json($query->latest('created_at')->paginate(20));
    }
}