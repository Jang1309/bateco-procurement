<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SsoApplication extends Model
{
    public const CODE_PROCUREMENT = 'procurement';

    public const CODE_BOFFICE = 'boffice';

    public const CODE_PORTAL = 'portal';

    public const CODE_ADMIN = 'admin';

    public const CODE_HRIS = 'hris';

    protected $fillable = [
        'code',
        'name',
        'client_id',
        'client_secret_hash',
        'client_secret_hash_previous',
        'previous_secret_expires_at',
        'callback_url',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'previous_secret_expires_at' => 'datetime',
    ];

    public function isActive(): bool
    {
        return (bool) $this->is_active;
    }
}
