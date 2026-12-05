<?php

namespace App\Providers;

use App\Events\MailNotificationSent;
use App\Listeners\MarkPrDocumentMailSent;
use App\Models\InventoryChemicalItem;
use App\Models\InventoryEquipmentItem;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Relation::enforceMorphMap([
            'chemical' => InventoryChemicalItem::class,
            'equipment' => InventoryEquipmentItem::class,
        ]);

        Event::listen(MailNotificationSent::class, MarkPrDocumentMailSent::class);

        Scramble::configure()->withDocumentTransformers(function (OpenApi $openApi) {
            $openApi->secure(SecurityScheme::http('bearer'));
        });

        RateLimiter::for('auth-login', function (Request $request) {
            $login = mb_strtolower((string) $request->input('username', ''));

            return Limit::perMinute(5)->by($request->ip().':'.$login);
        });

        RateLimiter::for('auth-refresh', function (Request $request) {
            return Limit::perMinute(10)->by($request->ip());
        });

        RateLimiter::for('auth-forgot-password', function (Request $request) {
            return Limit::perMinute(5)->by($request->ip());
        });

        RateLimiter::for('auth-2fa', function (Request $request) {
            $userId = $request->user()?->getAuthIdentifier();

            return Limit::perMinute(20)->by($userId !== null ? 'u:'.$userId : 'ip:'.$request->ip());
        });

        RateLimiter::for('auth-sso-login', function (Request $request) {
            $login = mb_strtolower((string) $request->input('username', ''));

            return Limit::perMinute(5)->by($request->ip().':sso-login:'.$login);
        });

        RateLimiter::for('auth-sso-verify', function (Request $request) {
            $clientId = mb_strtolower((string) $request->input('client_id', ''));

            return [
                Limit::perMinute(30)->by($request->ip().':sso:'.$clientId),
                Limit::perMinute(120)->by('sso-client:'.$clientId),
            ];
        });

        RateLimiter::for('auth-gateway-resume', function (Request $request) {
            return Limit::perMinute(60)->by($request->ip().':gateway-resume');
        });

        RateLimiter::for('auth-gateway-select', function (Request $request) {
            return Limit::perMinute(20)->by($request->ip().':gateway-select');
        });
    }
}
