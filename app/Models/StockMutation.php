<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockMutation extends Model
{
    const UPDATED_AT = null;

    protected $fillable = [
        'warehouse_id', 'product_id', 'user_id', 'type',
        'qty_change', 'stock_before', 'stock_after', 'reference_no', 'notes'
    ];

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}