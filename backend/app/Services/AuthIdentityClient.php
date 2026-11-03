<?php

namespace App\Services;

use App\Models\Profile;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\PersonalAccessToken;

class AuthIdentityClient
{
    public function call(string $op, array $args = []): mixed
    {
        $base = rtrim((string) config('services.identity.url'), '/');
        $clientId = (string) config('services.identity.client_id');
        $clientSecret = (string) config('services.identity.client_secret');
        if ($base === '' || $clientId === '' || $clientSecret === '') {
            abort(503, __('api.exceptions.unauthenticated'));
        }

        try {
            $response = Http::timeout(15)
                ->withHeaders([
                    'Accept' => 'application/json',
                ])
                ->post($base.'/api/internal/identity', [
                    'client_id' => $clientId,
                    'client_secret' => $clientSecret,
                    'op' => $op,
                    'args' => $args,
                ]);
        } catch (ConnectionException) {
            abort(503, __('api.exceptions.unauthenticated'));
        }

        if (! $response->successful()) {
            abort(503, __('api.exceptions.unauthenticated'));
        }

        return $response->json('data');
    }

    /** @return array<int, string> */
    public function intKeyMap(mixed $data): array
    {
        if (! is_array($data)) {
            return [];
        }

        $map = [];
        foreach ($data as $id => $value) {
            $map[(int) $id] = (string) $value;
        }

        return $map;
    }

    /** @return list<int> */
    public function intList(mixed $data): array
    {
        if (! is_array($data)) {
            return [];
        }

        return array_values(array_map(static fn ($id) => (int) $id, $data));
    }

    /** @param  array<string, mixed>  $args */
    public function users(array $args): \Illuminate\Support\Collection
    {
        $rows = $this->call('users_by_ids', $args);

        return collect(is_array($rows) ? $rows : [])->map(fn (array $row) => $this->userFromRow($row));
    }

    /** @param  array<string, mixed>  $payload */
    public function userFromIntrospect(array $payload): User
    {
        $body = is_array($payload['user'] ?? null) ? $payload['user'] : [];
        $profile = is_array($body['profile'] ?? null) ? $body['profile'] : [];
        $supplier = is_array($body['supplier'] ?? null) ? $body['supplier'] : [];
        $system = is_array($body['system_access'] ?? null) ? $body['system_access'] : [];
        $customerId = (int) ($supplier['customer_id'] ?? $profile['customer_id'] ?? 0);

        $user = $this->userFromRow([
            'id' => (int) ($body['id'] ?? 0),
            'username' => (string) ($body['username'] ?? ''),
            'type' => (string) ($body['type'] ?? ''),
            'language' => (string) ($body['language'] ?? 'vi'),
            'can_login_procurement' => (bool) ($system['procurement'] ?? false),
            'must_change_password' => (bool) ($body['must_change_password'] ?? false),
        ]);

        $profileModel = new Profile;
        $profileModel->exists = false;
        $profileModel->forceFill([
            'user_id' => (int) $user->id,
            'customer_id' => $customerId > 0 ? $customerId : null,
            'email' => $body['email'] ?? ($profile['email'] ?? null),
            'name' => $body['name'] ?? ($profile['name'] ?? null),
            'is_active' => true,
        ]);
        $user->setRelation('profile', $profileModel);

        $abilities = $payload['token_abilities'] ?? null;
        if (is_array($abilities)) {
            $token = new PersonalAccessToken;
            $token->abilities = $abilities;
            $user->withAccessToken($token);
        }

        return $user;
    }

    /** @param  array<string, mixed>  $row */
    public function userFromRow(array $row): User
    {
        $user = new User;
        $user->exists = false;
        $user->forceFill([
            'id' => (int) ($row['id'] ?? 0),
            'username' => (string) ($row['username'] ?? ''),
            'type' => (string) ($row['type'] ?? ''),
            'language' => (string) ($row['language'] ?? 'vi'),
            'can_login_procurement' => (bool) ($row['can_login_procurement'] ?? false),
            'must_change_password' => (bool) ($row['must_change_password'] ?? false),
            'password_changed_at' => empty($row['must_change_password']) ? now() : null,
        ]);

        return $user;
    }
}
