<?php

namespace App\Support;

use App\Models\User;

class LocalizedCatalog
{
    public static function resolveUserLocale(?User $user = null): string
    {
        $user = $user ?? auth()->user();
        if ($user instanceof User) {
            $lang = strtolower(trim((string) ($user->language ?? '')));
            if (in_array($lang, ['en', 'english'], true)) {
                return 'en';
            }
        }

        return app()->getLocale() === 'en' ? 'en' : 'vi';
    }

    public static function resolveName(?string $nameVi, ?string $nameEn, ?string $locale = null): string
    {
        $locale = $locale ?? self::resolveUserLocale();
        $nameVi = trim((string) ($nameVi ?? ''));
        $nameEn = trim((string) ($nameEn ?? ''));

        if ($locale === 'en' && $nameEn !== '') {
            return $nameEn;
        }

        return $nameVi !== '' ? $nameVi : $nameEn;
    }
}
