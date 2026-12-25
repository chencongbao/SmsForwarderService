<?php

namespace Chencongbao\SmsForwarderService;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Route;

class ServiceProvider extends \Illuminate\Support\ServiceProvider
{
    public function register()
    {
        $this->mergeConfigFrom(__DIR__.'/../config/sms-forwarder.php', 'sms-forwarder');
    }

    public function boot()
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        if (config('sms-forwarder.menu_in_helpers', false)) {
            $this->app['events']->listen('admin.helper-nodes', fn (int $parent) => Install::helperNodes($parent));
        } else {
            $this->app['events']->listen('admin:booted', static function () {
                if (\Dcat\Admin\Admin::user()?->isAdministrator()) {
                    \Dcat\Admin\Admin::menu()->add(Install::helperNodes(0), 20);
                }
            });
        }
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'sfs');
        $this->publishes([__DIR__.'/../config/sms-forwarder.php' => config_path('sms-forwarder.php')], 'sfs-config');
        if ($this->app->runningInConsole()) {
            $this->commands([Install::class, Maintain::class, SyncVersions::class]);
            $this->callAfterResolving(Schedule::class, static function (Schedule $schedule) {
                $schedule->command('sms-forwarder:versions')
                    ->everyFiveMinutes()->withoutOverlapping(2);
            });
            $this->callAfterResolving(Schedule::class, fn (Schedule $s) => $s->command('sms-forwarder:maintain')->everyMinute()->withoutOverlapping());
        }
        if ($this->app->routesAreCached()) {
            return;
        }
        Route::get('api/sms-forwarder/v1/webhook-key/{device}/{channel}', [WebhookKeys::class,'lookup'])
            ->middleware(['api','throttle:300,1,sfs-webhook-key']);
        Route::prefix('api/sms-forwarder/v1')->middleware(['api', 'throttle:60,1'])->group(function () {
            Route::post('register', [Api::class, 'register'])->middleware('throttle:6,1,sfs-register');
            foreach (['heartbeat', 'message', 'pulse', 'logout', 'apps', 'diagnostics', 'runtime', 'runlog', 'update'] as $op) {
                Route::post($op, [Api::class, 'signed'])->defaults('operation', $op);
            }
        });
        Route::group(['prefix' => config('admin.route.prefix', 'admin').'/sms-forwarder', 'domain' => config('admin.route.domain'), 'middleware' => config('admin.route.middleware', ['web', 'admin'])], function () {
            Route::get('{page}', [Dashboard::class, 'show'])->name('sfs.show');
            Route::post('{page}', [Dashboard::class, 'save'])->name('sfs.save');
        });
    }
}
