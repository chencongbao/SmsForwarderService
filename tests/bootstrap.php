<?php

use Chencongbao\SmsForwarderService\ServiceProvider;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;

$vendor = __DIR__.'/../vendor';
require_once $vendor.'/autoload.php';
Facade::clearResolvedInstances();
$tmp = sys_get_temp_dir().'/sfs-'.bin2hex(random_bytes(6));
mkdir($tmp, 0700);
register_shutdown_function(fn () => (new Illuminate\Filesystem\Filesystem)->deleteDirectory($tmp));
$app = new Application($tmp);
$app->instance('config', new Illuminate\Config\Repository([
    'app' => ['timezone' => 'UTC', 'key' => random_bytes(32), 'cipher' => 'AES-256-CBC', 'locale' => 'en', 'fallback_locale' => 'en', 'url' => 'https://sms.test'],
    'database' => ['default' => 'test', 'connections' => ['test' => ['driver' => 'sqlite', 'database' => ':memory:']]],
    'view' => ['paths' => [], 'compiled' => $tmp],
    'admin' => ['database' => collect(['users', 'roles', 'permissions', 'role_users', 'role_menu', 'role_permissions', 'permission_menu', 'menu'])->mapWithKeys(fn ($t) => [$t.'_table' => 'admin_'.$t])->all(), 'route' => ['prefix' => 'admin']],
    'sms-forwarder' => ['url' => 'https://sms.test', 'product'=>'demo-forwarder',
            'package'=>'org.example.forwarder', 'distribution_hosts'=>['apps.example.org']],
]));
$app->instance('request', Request::create('https://sms.test/'));
$app->instance('session', new Illuminate\Session\Store('sfs', new Illuminate\Session\ArraySessionHandler(60)));
$app['session']->start();
$app->instance('env', 'testing');
$app['config']->set('database.migrations', 'migrations');
$app['config']->set('admin.database.connection', 'test');
mkdir($tmp.'/config');
Facade::setFacadeApplication($app);
foreach (['Filesystem\Filesystem', 'Database\Database', 'Encryption\Encryption', 'Translation\Translation', 'Validation\Validation', 'View\View', 'Pagination\Pagination'] as $provider) {
    $app->register('Illuminate\\'.$provider.'ServiceProvider');
}
$app->register(ServiceProvider::class);
$app->boot();
