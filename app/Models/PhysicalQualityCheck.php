<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PhysicalQualityCheck extends Model
{
    protected $fillable = [
        'physical_parameter_id', 'batch_number', 'delivery_note_number',
        'received_at', 'supplier_name', 'amount', 'unit', 'notes', 'status',
        'checked_by', 'stock_movement_id',
    ];

    protected $casts = ['received_at' => 'date'];

    public function physicalParameter()
    {
        return $this->belongsTo(PhysicalParameter::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'checked_by');
    }

    public function stockMovement()
    {
        return $this->belongsTo(StockMovement::class);
    }
}
