<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TreasuryAuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'super_admin_id',
        'action',
        'amount',
        'currency',
        'address',
        'nowpayments_id',
        'ip',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'meta' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function () {
            return false;
        });
    }

    public function superAdmin(): BelongsTo
    {
        return $this->belongsTo(SuperAdmin::class);
    }
}
