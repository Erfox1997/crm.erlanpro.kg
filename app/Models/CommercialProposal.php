<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommercialProposal extends Model
{
    protected $fillable = [
        'company_id',
        'user_id',
        'manager_user_id',
        'number',
        'counterparty_name',
        'items',
        'total_amount',
        'discount_percent',
        'adjustment_type',
        'issued_on',
    ];

    protected function casts(): array
    {
        return [
            'items' => 'array',
            'total_amount' => 'decimal:2',
            'discount_percent' => 'decimal:2',
            'issued_on' => 'date',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_user_id');
    }
}
