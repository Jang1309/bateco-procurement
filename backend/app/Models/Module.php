<?php

namespace App\Models;

use App\Support\LocalizedCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Module extends Model
{
    protected $connection = 'procurement';

    protected $fillable = [
        'code',
        'name_vi',
        'name_en',
        'route',
        'is_active',
    ];

    protected $casts = [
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

    public function functions(): HasMany
    {
        return $this->hasMany(ModuleFunction::class, 'module_id');
    }

    /** @return array<string, mixed> */
    public function toApiPayload(): array
    {
        return [
            'id' => (int) $this->id,
            'code' => (string) $this->code,
            'name' => $this->name,
            'name_vi' => (string) ($this->attributes['name_vi'] ?? ''),
            'name_en' => (string) ($this->attributes['name_en'] ?? ''),
            'route' => $this->route,
            'is_active' => (bool) $this->is_active,
        ];
    }
}
