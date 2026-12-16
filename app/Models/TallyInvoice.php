<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TallyInvoice extends Model
{
    protected $connection = 'pgsql_billing';

    protected $table = 'tally_invoices';

    protected $fillable = [
        'order_id',
        'order_no',
        'invoice_no',
        'invoice_date',
        'tally_ref',
        'irn',
        'subtotal',
        'gst_amount',
        'total_amount',
        'pdf_url',
        'status',
        'raw_payload',
    ];

    protected $casts = [
        'invoice_date' => 'date',
        'subtotal' => 'decimal:2',
        'gst_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'raw_payload' => 'array',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }
}
