<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    private ?string $passwordResetEmail = null;

    protected $fillable = [
        'username', 'password', 'type', 'language', 'mode_switch',
        'can_login_boffice', 'can_login_procurement', 'can_login_portal', 'can_login_admin', 'can_login_hris',
        'can_online_punch',
        'failed_login_attempts', 'last_failed_login_at', 'locked_until',
        'password_changed_at', 'must_change_password', 'is_two_factor_enabled', 'two_factor_secret',
        'last_login_at',
        'created_by_user_id',
        'cert_activated', 'signature_image', 'approval_signature_image', 'digital_signature_provider',
        'digital_signature_username', 'digital_signature_password', 'misa_signature_images',
    ];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'digital_signature_password'];

    protected $casts = [
        'password' => 'hashed',
        'last_login_at' => 'datetime',
        'last_failed_login_at' => 'datetime',
        'locked_until' => 'datetime',
        'password_changed_at' => 'datetime',
        'must_change_password' => 'boolean',
        'mode_switch' => 'boolean',
        'is_two_factor_enabled' => 'boolean',
        'can_login_boffice' => 'boolean',
        'can_login_procurement' => 'boolean',
        'can_login_portal' => 'boolean',
        'can_login_admin' => 'boolean',
        'can_login_hris' => 'boolean',
        'can_online_punch' => 'boolean',
        'failed_login_attempts' => 'integer',
        'two_factor_secret' => 'encrypted',
        'cert_activated' => 'boolean',
    ];

    public function profile(): HasOne
    {
        return $this->hasOne(Profile::class, 'user_id', 'id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'created_by_user_id', 'id');
    }

    public function functionAccess(): HasMany
    {
        return $this->hasMany(UserFunctionAccess::class, 'user_id');
    }

    public function setPasswordResetEmail(?string $email): self
    {
        $email = is_string($email) ? trim($email) : null;
        $this->passwordResetEmail = $email !== '' ? $email : null;

        return $this;
    }

    public function getEmailForPasswordReset(): string
    {
        if (is_string($this->passwordResetEmail) && $this->passwordResetEmail !== '') {
            return $this->passwordResetEmail;
        }

        $profileEmail = trim((string) ($this->profile?->email ?? ''));
        if ($profileEmail !== '') {
            return $profileEmail;
        }

        return $this->username;
    }

    public function canLoginToApp(string $appCode): bool
    {
        return match (strtolower(trim($appCode))) {
            SsoApplication::CODE_BOFFICE => (bool) $this->can_login_boffice,
            SsoApplication::CODE_PROCUREMENT => (bool) $this->can_login_procurement,
            SsoApplication::CODE_PORTAL => (bool) $this->can_login_portal,
            SsoApplication::CODE_ADMIN => (bool) $this->can_login_admin,
            SsoApplication::CODE_HRIS => (bool) $this->can_login_hris,
            default => false,
        };
    }
    public function isInternalLike(): bool
    {
        return in_array((string) $this->type, ['internal', 'other'], true);
    }

    public function requiresPasswordChange(): bool
    {
        if (! in_array((string) $this->type, ['internal', 'supplier', 'other'], true)) {
            return false;
        }

        if ($this->must_change_password) {
            return true;
        }

        return $this->password_changed_at === null;
    }

    /**
     * @param  list<mixed>  $ids
     * @return array<int, string>
     */
    public static function usernamesByIds(array $ids): array
    {
        $client = app(\App\Services\AuthIdentityClient::class);

        return $client->intKeyMap($client->call('usernames_by_ids', ['ids' => $ids]));
    }

    /** @return list<int> */
    public static function idsByUsername(string $type, string $value): array
    {
        $client = app(\App\Services\AuthIdentityClient::class);

        return $client->intList($client->call('ids_by_username', ['type' => $type, 'value' => $value]));
    }

    /** @return list<int> */
    public static function orderedIds(string $direction): array
    {
        $client = app(\App\Services\AuthIdentityClient::class);

        return $client->intList($client->call('ordered_user_ids', [
            'direction' => strtolower($direction) === 'desc' ? 'desc' : 'asc',
        ]));
    }

    /** @return list<int> */
    public static function allIds(): array
    {
        $client = app(\App\Services\AuthIdentityClient::class);

        return $client->intList($client->call('all_user_ids'));
    }
}
