<?php

use Chencongbao\SmsForwarderService\Dashboard;
use Chencongbao\SmsForwarderService\Events;
use Chencongbao\SmsForwarderService\Hub;
use Chencongbao\SmsForwarderService\Install;
use Chencongbao\SmsForwarderService\Maintain;
use Chencongbao\SmsForwarderService\ServiceProvider;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

$vendor = is_file(__DIR__.'/../vendor/autoload.php') ? __DIR__.'/../vendor' : __DIR__.'/../../../../vendor';
$loader = require $vendor.'/autoload.php';
$loader->addPsr4('Chencongbao\\SmsForwarderService\\', __DIR__.'/../src');
$tmp = sys_get_temp_dir().'/sfs-'.bin2hex(random_bytes(6));
mkdir($tmp, 0700);
register_shutdown_function(fn () => (new Illuminate\Filesystem\Filesystem)->deleteDirectory($tmp));
$app = new Application($tmp);
$app->instance('config', new Illuminate\Config\Repository([
    'app' => ['key' => random_bytes(32), 'cipher' => 'AES-256-CBC', 'locale' => 'en', 'fallback_locale' => 'en', 'url' => 'https://sms.test'],
    'database' => ['default' => 'test', 'connections' => ['test' => ['driver' => 'sqlite', 'database' => ':memory:']]],
    'view' => ['paths' => [], 'compiled' => $tmp],
    'admin' => ['database' => collect(['users', 'roles', 'permissions', 'role_users', 'role_menu', 'role_permissions', 'permission_menu', 'menu'])->mapWithKeys(fn ($t) => [$t.'_table' => 'admin_'.$t])->all(), 'route' => ['prefix' => 'admin']],
    'sms-forwarder' => ['url' => 'https://sms.test'],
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
function check($test, $msg)
{
    if (! $test) {
        throw new RuntimeException($msg);
    }
    echo "PASS $msg\n";
}
require $vendor.'/dcat/laravel-admin/database/migrations/2016_01_04_173148_create_admin_tables.php';
(new CreateAdminTables)->up();
$m = require glob(__DIR__.'/../database/migrations/*.php')[0];
$app->register(Illuminate\Database\MigrationServiceProvider::class);
$app->instance('composer', new Illuminate\Support\Composer($app['files'], $tmp));
$console = new Illuminate\Console\Application($app, $app['events'], $app->version());
$console->resolveCommands([Install::class, Illuminate\Database\Console\Migrations\MigrateCommand::class, Illuminate\Database\Console\Migrations\InstallCommand::class, Illuminate\Foundation\Console\VendorPublishCommand::class]);
$console->setContainerCommandLoader();
foreach ([1, 2] as $i) {
    check($console->call('sms-forwarder:install', ['--no-interaction' => true]) === 0, 'install '.$i);
}
check(is_file($tmp.'/config/sms-forwarder.php'), 'published config');
check(DB::table('admin_menu')->count() === 0 && DB::table('admin_permissions')->count() === 0 && DB::table('admin_permission_menu')->count() === 0, 'no assignable admin permissions or database menu');
$nodes=Install::helperNodes(1);
check(count($nodes)===9 && $nodes[0]['parent_id']===1 && count(array_filter($nodes,fn($n)=>$n['parent_id']===$nodes[0]['id']))===8,'developer tools menu tree');
$events = [];
foreach ([Events\DeviceOnline::class, Events\DeviceOffline::class, Events\SmsReceived::class, Events\NotificationReceived::class] as $event) {
    Event::listen($event, function ($e) use (&$events) {
        $events[] = get_class($e);
    });
}
$id = (string) Str::uuid();
$key = bin2hex(random_bytes(32));
function callApi($op, $data, $nonce = null, $bad = false, $time = null, $origin = 'https://sms.test')
{
    global $app,$id,$key;
    $path = '/api/sms-forwarder/v1/'.$op;
    $body = json_encode($data);
    $t = (string) ($time ?? time());
    $n = $nonce ?? (string) Str::uuid();
    $sig = hash_hmac('sha256', implode("\n", ['POST', $path, $id, $t, $n, hash('sha256', $body)]), $bad ? 'bad' : $key);
    $r = Request::create($origin.$path, 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_DEVICE' => $id, 'HTTP_X_TIME' => $t, 'HTTP_X_NONCE' => $n, 'HTTP_X_SIGNATURE' => $sig], $body);
    $app->instance('request', $r);
    $route = $app['router']->getRoutes()->match($r);

    return $route->run();
}
$reg = ['id' => $id, 'name' => 'demo', 'secret' => $key];
check(callApi('register', $reg, origin: 'http://sms.test')->status() === 403, 'HTTPS required');
check(callApi('register', $reg, origin: 'https://other.test')->status() === 403, 'reject other hosts');
check(callApi('register', $reg)->getData()->status === 'pending', 'registration');
check(callApi('register', $reg)->status() === 200, 'idempotent register');
check(callApi('heartbeat', [], bad: true)->status() === 401, 'reject forged request');
check(callApi('heartbeat', [], time: time() - 600)->status() === 401, 'reject stale request');
$n = (string) Str::uuid();
check(callApi('heartbeat', [], $n)->status() === 200 && callApi('heartbeat', [], $n)->status() === 409, 'reject replay');
check(callApi('message', [])->status() === 403, 'pending blocked');
$approve = ['id' => $id, 'action' => 'approve'];
try {
    Dashboard::change('devices', $approve + ['code' => 'wrong'], 'admin');
    throw new RuntimeException('code');
} catch (HttpExceptionInterface $e) {
    check($e->getStatusCode() === 422, 'pairing code');
}
Dashboard::change('devices', $approve + ['code' => Hub::code($id, $key)], 'admin');
Dashboard::change('rules', ['id' => $id, 'sms' => '10001', 'notification' => 'com.demo'], 'admin');
Dashboard::change('config', ['id' => $id, 'enabled' => 1, 'name' => 'demo'], 'admin');
$beat = ['accepted' => 0, 'battery' => 87, 'network' => 'wifi', 'sims' => [['slot' => 0, 'carrier' => 'demo']]];
$config = callApi('heartbeat', $beat)->getData();
check($config->revision === 3 && count($config->rules) === 2 && $config->enabled, 'sync exact rules');
$msg = ['message_id' => (string) Str::uuid(), 'source' => '10001', 'content' => '测试 + 42', 'type' => 'sms', 'received_at' => time(), 'revision' => 3];
check(callApi('message', $msg)->status() === 403, 'phone confirmation required');
$beat['accepted'] = 3;
callApi('heartbeat', $beat);
check(callApi('message', array_replace($msg, ['source' => '10002']))->status() === 403, 'reject unlisted source');
check(callApi('message', $msg)->getData()->duplicate === false && callApi('message', $msg)->getData()->duplicate === true, 'message idempotency');
check(! str_contains(DB::table('sfs_messages')->value('payload'), '测试') && DB::table('sfs_devices')->value('secret') !== $key, 'encrypted storage');
check(callApi('message', array_replace($msg, ['source' => 'com.demo', 'type' => 'notification', 'message_id' => (string) Str::uuid()]))->status() === 200, 'notification');
Dashboard::change('rules', ['id' => $id, 'sms' => '10001'], 'admin');
check(callApi('message', $msg)->status() === 403, 'changes invalidate old consent');
DB::table('sfs_devices')->update(['last_seen' => now()->subHours(2)]);
(new Maintain)->handle();
(new Maintain)->handle();
check($events === [Events\DeviceOnline::class, Events\SmsReceived::class, Events\NotificationReceived::class, Events\DeviceOffline::class], 'events once per transition');
Dashboard::change('devices', ['id' => $id, 'action' => 'revoke'], 'admin');
check(callApi('heartbeat', $beat)->status() === 401, 'revocation');
$token = bin2hex(random_bytes(32));
DB::table('sfs_tokens')->insert(['digest' => hash('sha256', $token), 'expires_at' => now()->addMinutes(5)]);
check(str_contains(Dashboard::qrSvg(Hub::url(), $token), '<svg'), 'local QR rendering');
DB::table('sfs_settings')->where('id', 1)->update(['registration' => false]);
$reg['id'] = (string) Str::uuid();
check(callApi('register', $reg)->status() === 403, 'QR-only mode blocks manual registration');
$reg['token'] = bin2hex(random_bytes(32));
DB::table('sfs_tokens')->insert(['digest' => hash('sha256', $reg['token']), 'expires_at' => now()->subMinute()]);
check(callApi('register', $reg)->status() === 403, 'expired QR rejected');
$reg['token'] = $token;
$reg['id'] = (string) Str::uuid();
check(callApi('register', $reg)->getData()->status === 'active', 'QR bind');
$reg['id'] = (string) Str::uuid();
check(callApi('register', $reg)->status() === 403, 'single use token');
$app['router']->getRoutes()->refreshNameLookups();
foreach (Install::PAGES as $page => $name) {
    $devices = DB::table('sfs_devices')->paginate(30);
    $rows = match ($page) {
        'sms','notification' => DB::table('sfs_messages')->where('type', $page)->paginate(30),'logs' => DB::table('sfs_logs')->paginate(30),default => $devices
    };
    $settings = DB::table('sfs_settings')->first();
    $rules = collect();
    $url = Hub::url();
    $qr = null;
    check(str_contains(view('sfs::dashboard', compact('page', 'devices', 'rows', 'settings', 'rules', 'url', 'qr'))->render(), $name), 'view '.$page);
}
DB::table('sfs_messages')->update(['created_at' => now()->subDays(31)]);
(new Maintain)->handle();
check(DB::table('sfs_messages')->count() === 0 && DB::table('sfs_logs')->count() > 0, 'retention independent of current logs');
$m->down();
check(! Schema::hasTable('sfs_devices') && Schema::hasTable('admin_menu'), 'isolated schema rollback');
