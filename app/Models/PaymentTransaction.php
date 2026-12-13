<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A bank transfer reported by a payment provider (SePay), kept for reconciliation and to ignore duplicate deliveries.
 *
 * @property string $result matched | underpaid | no_order | already_paid | ignored
 */
#[Fillable(['provider', 'provider_txn_id', 'order_id', 'gateway', 'account_number', 'transfer_type', 'amount', 'content', 'reference_code', 'transacted_at', 'result', 'payload'])]
class PaymentTransaction extends Model
{
    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'transacted_at' => 'datetime',
            'payload' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
