<?php

namespace Tests\Unit\Mobile;

use App\Http\Middleware\AuthenticateViaAuth;
use App\Http\Middleware\EnsureAppBoundToken;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\EnsureSupplierUser;
use App\Http\Middleware\RequireUploadScanning;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class MobileLifecycleRouteContractTest extends TestCase
{
    public function test_supplier_routes_aliased_under_mobile_api(): void
    {
        $paths = collect(Route::getRoutes())->map(fn ($r) => $r->uri())->all();

        $this->assertTrue(in_array('api/supplier/quotations', $paths, true));
        $this->assertTrue(in_array('mobile/api/supplier/quotations', $paths, true));
        $this->assertTrue(in_array('api/goods-requests/request-inquiry', $paths, true));
        $this->assertTrue(in_array('mobile/api/goods-requests/request-inquiry', $paths, true));
        $this->assertTrue(in_array('mobile/api/imports/purchase-goods-prices', $paths, true));
        $this->assertTrue(in_array('mobile/api/imports/{uuid}/file', $paths, true));
    }

    public function test_middleware_runtime_order_on_mobile_api(): void
    {
        $route = Route::getRoutes()->match(Request::create('/mobile/api/supplier/quotations', 'GET'));
        $stack = app('router')->gatherRouteMiddleware($route);

        $this->assertSame([
            \App\Http\Middleware\SetApiLocale::class,
            RequireUploadScanning::class,
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
            AuthenticateViaAuth::class,
            EnsureSupplierUser::class,
            EnsureAppBoundToken::class.':procurement',
        ], $stack);
    }

    public function test_mobile_import_upload_and_download_routes_alias_web_handlers(): void
    {
        $routes = collect(Route::getRoutes());

        $webUpload = $routes->first(fn ($r) => $r->uri() === 'api/imports/purchase-goods-prices' && in_array('POST', $r->methods(), true));
        $mobileUpload = $routes->first(fn ($r) => $r->uri() === 'mobile/api/imports/purchase-goods-prices' && in_array('POST', $r->methods(), true));
        $webFile = $routes->first(fn ($r) => $r->uri() === 'api/imports/{uuid}/file' && in_array('GET', $r->methods(), true));
        $mobileFile = $routes->first(fn ($r) => $r->uri() === 'mobile/api/imports/{uuid}/file' && in_array('GET', $r->methods(), true));

        $this->assertNotNull($webUpload);
        $this->assertNotNull($mobileUpload);
        $this->assertNotNull($webFile);
        $this->assertNotNull($mobileFile);

        $this->assertSame($webUpload->getActionName(), $mobileUpload->getActionName());
        $this->assertSame($webFile->getActionName(), $mobileFile->getActionName());

        $this->assertFalse(collect($mobileUpload->gatherMiddleware())->contains('auth:sanctum'));
        $this->assertTrue(collect(app('router')->gatherRouteMiddleware($mobileUpload))->contains(
            AuthenticateViaAuth::class
        ));
    }

    public function test_mobile_auth_paths_are_not_hosted_here(): void
    {
        $paths = collect(Route::getRoutes())->map(fn ($r) => $r->uri())->all();

        $this->assertFalse(in_array('mobile/auth/login', $paths, true));
        $this->assertFalse(in_array('api/auth/login', $paths, true));
        $this->assertFalse(class_exists(EnsurePasswordChanged::class) && in_array('mobile/auth/me', $paths, true));
    }
}
