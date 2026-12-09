<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Slip extends Model
{
    protected $fillable = [
        'zone_id',
        'code',
        'sort_order',
        'max_aforo_ft',
        'status',
    ];

    protected $casts = [
        'sort_order' => 'integer',
        'max_aforo_ft' => 'decimal:2',
    ];

    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    public function boats(): HasMany
    {
        return $this->hasMany(Boat::class);
    }

    public function syncStatus(): void
    {
        $hasBoatInMarina =$this->boats()
            ->whereNull('deleted_at')
            ->where('navigation_status', 'en_marina')
            ->exists();

        $this->update([
            'status' => $hasBoatInMarina ? 'occupied' : 'free',
        ]);
    }
}
