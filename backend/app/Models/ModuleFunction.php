<?php

namespace App\Models;

use App\Support\LocalizedCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ModuleFunction extends Model
{
    protected $connection = 'procurement';

    protected $fillable = [
        'module_id',
        'code',
        'name_vi',
        'name_en',
        'is_active',
    ];

    protected $casts = [
        'module_id' => 'integer',
        'is_active' => 'boolean',
    ];

    protected $appends = [
        'name',
    ];

    public function getNameAttribute(): string
    {
        return LocalizedCatalog::resolveName(
            $this->attributes['name_vi'] ?? null,
            $this->attributes['name_en'] ?? null,
        );
    }

    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class, 'module_id');
    }

    /** @return array<string, mixed> */
    public function toApiPayload(): array
    {
        return [
            'id' => (int) $this->id,
            'module_id' => (int) $this->module_id,
            'code' => (string) $this->code,
            'name' => $this->name,
            'name_vi' => (string) ($this->attributes['name_vi'] ?? ''),
            'name_en' => (string) ($this->attributes['name_en'] ?? ''),
            'is_active' => (bool) $this->is_active,
        ];
    }
}
