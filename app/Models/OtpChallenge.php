<?php

namespace App\Models;

use App\Enums\OtpPurpose;
use Illuminate\Database\Eloquent\Model;

class OtpChallenge extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'purpose',
        'subject_type',
        'subject_id',
        'destination',
        'channel',
        'code_hash',
        'expires_at',
        'attempts',
        'max_attempts',
        'resend_available_at',
        'consumed_at',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'purpose' => OtpPurpose::class,
            'expires_at' => 'datetime',
            'resend_available_at' => 'datetime',
            'consumed_at' => 'datetime',
            'meta' => 'array',
            'attempts' => 'integer',
            'max_attempts' => 'integer',
        ];
    }

    public function isOpen(): bool
    {
        return $this->consumed_at === null
            && $this->expires_at->isFuture()
            && $this->attempts < $this->max_attempts;
    }
}
