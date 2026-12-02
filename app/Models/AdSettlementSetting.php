<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdSettlementSetting extends Model
{
    protected $fillable = [
        'started_on',
        'started_by',
    ];

    protected function casts(): array
    {
        return [
            'started_on' => 'date',
        ];
    }

    public function starter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    public static function current(): self
    {
        return static::query()->first() ?? new static();
    }
}
