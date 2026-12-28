<?php

use Chencongbao\SmsForwarderService\Dashboard;
use Chencongbao\SmsForwarderService\DeviceProfile;
use Chencongbao\SmsForwarderService\DeviceOverview;
use Chencongbao\SmsForwarderService\Events;
use Chencongbao\SmsForwarderService\Hub;
use Chencongbao\SmsForwarderService\Install;
use Chencongbao\SmsForwarderService\Maintain;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

require __DIR__.'/bootstrap.php';
function check($test, $msg)
{
    if (! $test) {
        throw new RuntimeException($msg);
    }
    echo "PASS $msg\n";
}
require $vendor.'/dcat/laravel-admin/database/migrations/2016_01_04_173148_create_admin_tables.php';
(new CreateAdminTables)->up();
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
check(! Schema::hasTable('users') && ! Schema::hasTable('sms_payment_results'), 'no host tables required');
check(!Schema::hasTable('sfs_tokens'), 'fresh install omits obsolete tokens table');
check(!Schema::hasColumn('sfs_devices', 'owner_name'), 'fresh install omits obsolete owner name');
check(!Schema::hasColumn('sfs_devices', 'owner_id') && Schema::hasColumn('sfs_devices', 'installation_hash'), 'device installation without owner column');
check(DB::table('sms_forwarding_config')->count() === 1, 'install is idempotent');
$nodes = Install::helperNodes(1);
check(count($nodes) === 4 && $nodes[0]['parent_id'] === 1 && count(array_filter($nodes, fn ($n) => $n['parent_id'] === $nodes[0]['id'])) === 3, 'developer tools menu tree');
DB::beginTransaction();
require __DIR__."/transport.php";
DB::rollBack();
$events = [];
foreach ([Events\DeviceOnline::class, Events\DeviceOffline::class] as $event) {
    Event::listen($event, function ($e) use (&$events) {
        $events[] = get_class($e);
    });
}
$id = (string) Str::uuid();
$key = bin2hex(random_bytes(32));
require_once __DIR__.'/secure-client.php';
function callApi($op, $data, $nonce = null, $bad = false, $time = null, $origin = 'https://sms.test')
{
    global $app,$id,$key;
    return secureTestRequest($id,$key,$origin,$op,$data,$nonce,$bad,$time);
}
$legacy = Request::create('https://sms.test/api/forwarder/register','POST',[],[],[],['CONTENT_TYPE'=>'application/json'],'{}');
check((new \Chencongbao\SmsForwarderService\Api)->register($legacy)->status()===426,'legacy registration refused');
$device=connectTestDevice(bin2hex(random_bytes(32)));
$id=$device->id;
$key=$device->secret;
check(callApi('heartbeat', [], origin:'http://sms.test')->status()===403,'HTTPS required');
check(callApi('heartbeat', [], origin:'https://other.test')->status()===403,'host mismatch');
check(callApi('heartbeat', [], bad: true)->status() === 401, 'reject forged request');
check(callApi('heartbeat', [], time: time() - 600)->status() === 401, 'reject stale request');
$n = (string) Str::uuid();
check(callApi('heartbeat', [], $n)->status() === 200 && callApi('heartbeat', [], $n)->status() === 409, 'reject replay');
check(callApi('webhook', [])->status() === 403, 'pending blocked');
check(callApi('heartbeat', [])->getData()->approval === 'pending', 'default pending after pairing');
DB::table('sfs_settings')->where('id',1)->update(['version_catalog'=>'{"paused":true}']);
foreach (['pending','disabled'] as $gate) {
    DB::table('sfs_devices')->where('id',$id)->update(['approval'=>$gate]);
    $blocked=callApi('heartbeat',['model'=>'Test','channel_settings'=>true])->getData();
    check(!$blocked->enabled && $blocked->approval===$gate && $blocked->updates && $blocked->runtime_status &&
        $blocked->run_log && !isset($blocked->policy) && !isset($blocked->channel_settings), $gate.' management without forwarding');
    check(callApi('update',['package'=>'org.example.forwarder','build'=>300066])->status()===200,$gate.' signed update');
    check(callApi('webhook',[])->status()===403 && callApi('diagnostics',[])->status()===403,$gate.' forwarding denied');
}
DB::table('sfs_settings')->where('id',1)->update(['version_catalog'=>null]);
DB::table('sfs_devices')->where('id',$id)->update(['approval'=>'approved']);
DB::table('sms_forwarding_config')->update(['settings'=>json_encode(['general'=>['sms'=>true,'notification'=>true,
    'sms_sources'=>['10001'],'notification_sources'=>['com.demo']]])]);
DB::table('sfs_devices')->where('id',$id)->update(['revision'=>2]);
Dashboard::change('config', ['id' => $id, 'enabled' => 1, 'name' => 'demo'], 'admin');
$beat = ['managed_version'=>8,'version'=>'test-managed8','accepted' => 0, 'battery' => 87, 'network' => 'wifi', 'sims' => [['slot' => 0, 'carrier' => 'demo']]];
$config = callApi('heartbeat', $beat)->getData();
check($config->revision === 3 && count($config->rules) === 2 && $config->enabled, 'sync exact rules');
$profileBeat = $beat + ['model' => 'Phone X', 'cards' => [['slot'=>0, 'subscription'=>12, 'phone'=>'9812345678']]];
check($config->device_profile && callApi('heartbeat', $profileBeat)->status() === 200, 'SIM profile support');
$current = fn () => DB::table('sfs_devices')->where('id', $id)->first();
$edit = ['id'=>$id, 'action'=>'edit', 'name'=>'Counter 1', 'stamp'=>DeviceProfile::stamp($current()),
    'slots'=>[['manual'=>'9800001234','note'=>'Main'], ['note'=>'Spare']]];
Dashboard::change('devices', $edit, 'admin');
callApi('heartbeat', $profileBeat);
$list = DeviceOverview::render(Request::create('/devices'));
$snapshot = DeviceOverview::render(Request::create('/devices','GET',['page'=>1]), true);
check(str_contains($snapshot['rows'], 'data-device-id') && str_contains($list, $snapshot['rows'])
    && !str_contains($snapshot['rows'], '<script') && isset($snapshot['alerts'], $snapshot['pager']), 'device list refresh fragments');
$second = DeviceOverview::render(Request::create('/devices','GET',['page'=>2]), true);
check(str_contains($second['pager'], '上一页') && str_contains($second['rows'], '暂无设备'), 'refresh respects page');
check(substr_count($list, '<th>') === 9 && !str_contains($list, '设备唯一标识') && !str_contains($list, 'SIM 卡 / 备注'), 'nine device columns');
check(str_contains($list, '<dialog id="sf-edit"') && str_contains($list, 'data-edit-url='), 'device edit dialog');
check(str_contains($list, 'Counter 1') && !str_contains($list, '98****1234') && !str_contains($list, 'Main') &&
    !str_contains($list, '9800001234') && !str_contains($current()->device_profile, '9812345678'), 'SIM details hidden from list');
check(str_contains(DeviceOverview::render(Request::create('/devices', 'GET', ['edit'=>$id])), 'Spare'), 'edit both SIM slots');
$profileBeat['cards'][0]['subscription'] = 14;
callApi('heartbeat', $profileBeat);
$slots = fn () => DeviceProfile::read($current())['slots'];
$slot = $slots()[0];
check($slot['pending'] === '9812345678' && DeviceProfile::number($slot) === '9800001234' &&
    $slot['note'] === 'Main' && $current()->revision == 3, 'manual number and notes preserved pending review');
$list = DeviceOverview::render(Request::create('/devices'));
check(str_contains($list, '新号码待确认') && !str_contains($list, 'Main') && !str_contains($list, '9812345678'), 'pending notice masked');
$form = DeviceOverview::render(Request::create('/devices', 'GET', ['edit'=>$id]));
check(str_contains($form, '保留原号码 · 9800001234') && str_contains($form, '使用新号码 · 9812345678'), 'explicit number choices');
$decide = function ($choice) use ($current, $edit) {
    $request = $edit;
    $request['stamp'] = DeviceProfile::stamp($current());
    $request['slots'] = [['decision'=>$choice, 'note'=>'tamper', 'manual'=>'11111111'], []];
    Dashboard::change('devices', $request, 'admin');
};
try {
    $decide(null);
    check(false, 'missing decision');
} catch (HttpExceptionInterface $e) {
    check($e->getStatusCode() === 422, 'require explicit decision');
}
$decide('keep');
callApi('heartbeat', $profileBeat);
check(!isset($slots()[0]['pending']) && DeviceProfile::number($slots()[0]) === '9800001234' &&
    $slots()[0]['note'] === 'Main', 'keep suppresses repeated candidate');
$profileBeat['cards'][0]['phone'] = '9822222222';
$profileBeat['cards'][] = ['slot'=>1,'subscription'=>32,'phone'=>'9833333333'];
callApi('heartbeat', $profileBeat);
check($slots()[0]['pending'] === '9822222222' && DeviceProfile::number($slots()[1]) === '9833333333', 'new candidate and second slot');
$stale = $edit;
$stale['stamp'] = DeviceProfile::stamp($current());
$stale['slots'][0]['decision'] = 'replace';
$profileBeat['cards'][0]['phone'] = '9844444444';
callApi('heartbeat', $profileBeat);
try {
    Dashboard::change('devices', $stale, 'admin');
    check(false, 'stale candidate');
} catch (HttpExceptionInterface $e) {
    check($e->getStatusCode() === 409, 'reject stale candidate');
}
$decide('replace');
check(DeviceProfile::number($slots()[0]) === '9844444444' && !isset($slots()[0]['pending']) &&
    $slots()[0]['note'] === 'Main' && $slots()[1]['note'] === 'Spare', 'replace only selected number and preserve notes');
$profileBeat['cards'][0]['subscription'] = 99;
callApi('heartbeat', $profileBeat);
check(!isset($slots()[0]['pending']), 'same number different subscription');
unset($profileBeat['cards'][0]['phone'], $profileBeat['cards'][1]);
callApi('heartbeat', $profileBeat);
check(DeviceProfile::number($slots()[0]) === '9844444444' && DeviceProfile::number($slots()[1]) === '9833333333' &&
    $slots()[0]['note'] === 'Main' && $slots()[1]['note'] === 'Spare', 'unreadable number and missing SIM retain both records');
$profileBeat['cards'][0]['phone'] = '9855555555';
callApi('heartbeat', $profileBeat);
check($slots()[0]['pending'] === '9855555555' && DeviceProfile::number($slots()[0]) === '9844444444', 'automatic number changes require review');
callApi('heartbeat', $beat + ['cards'=>[]]);
check(!isset($slots()[0]['pending']) && DeviceProfile::number($slots()[0]) === '9844444444', 'empty slots cancel obsolete candidate only');
try {
    Dashboard::change('devices', $edit, 'admin');
    check(false, 'stale edit');
} catch (HttpExceptionInterface $e) {
    check($e->getStatusCode() === 409, 'reject stale edit');
}
$msg = ['message_id' => (string) Str::uuid(), 'source'=>'10001','slot'=>0,
    'content'=>'Example message sampleRef', 'type' => 'sms', 'received_at' => time(), 'revision' => 3];
check(callApi('webhook', $msg)->status() === 403, 'phone confirmation required');
$beat['accepted'] = 3;
callApi('heartbeat', $beat);
require __DIR__.'/diagnostics.php';
require __DIR__.'/runtime.php';
require __DIR__.'/versions.php';
require __DIR__.'/runlog.php';
check(callApi('webhook', array_replace_recursive($msg, ['source' => '10002']))->status() === 403, 'reject unlisted source');
check(callApi('webhook', $msg)->getData()->delivery === 'received' && callApi('webhook', $msg)->getData()->delivery === 'received', 'repeated receipts are delivered');
check(! str_contains(DB::table('sfs_messages')->value('payload'), 'sampleRef') && DB::table('sfs_devices')->value('secret') !== $key, 'encrypted storage');
$notification = array_replace($msg,['type'=>'notification','message_id'=>(string)Str::uuid()]);
$notification['source']='com.demo';
unset($notification['slot']);
check(callApi('webhook', $notification)->getData()->delivery === 'received', 'notification');
DB::table('sfs_devices')->where('id',$id)->update(['revision'=>4,'accepted'=>0]);
check(callApi('webhook', $msg)->status() === 403, 'changes invalidate old consent');
check(callApi('diagnostics',$eventsBatch)->status() === 403, 'diagnostics require active consent');
DB::table('sfs_devices')->update(['last_seen' => now()->subHours(2)]);
(new Maintain)->handle();
(new Maintain)->handle();
check($events === [Events\DeviceOnline::class, Events\DeviceOffline::class], 'events once per transition');
Dashboard::change('devices', ['id' => $id, 'action' => 'revoke'], 'admin');
check(callApi('heartbeat', $beat)->status() === 401, 'revocation');
DB::table('sfs_settings')->where('id',1)->update(['registration'=>false]);
$legacy->headers->set('X-Protocol','2');
check((new \Chencongbao\SmsForwarderService\Api)->register($legacy)->status()===403,'registration disabled');
DB::table('sfs_settings')->where('id',1)->update(['registration'=>true]);
$app['router']->getRoutes()->refreshNameLookups();
foreach (Install::PAGES as $page => $name) {
    if ($page === 'versions') {
        check(str_contains(\Chencongbao\SmsForwarderService\Versions::render(),'产品页地址'),'versions menu');
        continue;
    }
    if ($page === 'enhanced') {
        check(!str_contains(view('sfs::enhanced', ['policy'=>[]])->render(), '额外消除应用通知'), 'view enhanced');
        continue;
    }
    if ($page === 'general') {
        $html = view('sfs::general', ['policy'=>['global_revision'=>1]])->render();
        foreach (['发现蓝牙设备服务','GPS 定位服务','短信指令','靠近听筒关屏'] as $removed) {
            check(!str_contains($html, $removed), 'removed '.$removed);
        }
        check(str_contains($html, 'name="retries" value="3"') && str_contains($html, 'name="timeout" value="10"')
            && str_contains($html, 'data-retries="3"') && str_contains($html, 'data-timeout="10"'), 'request defaults');
        $custom = view('sfs::general', ['policy'=>['global_revision'=>1,'general'=>['retries'=>0,'timeout'=>25]]])->render();
        check(str_contains($custom, 'name="retries" value="0"') && str_contains($custom, 'name="timeout" value="25"'), 'preserve explicit request settings');
        check(str_contains($html, '转发短信广播') && !str_contains($html, '额外消除应用通知') && !str_contains($html, 'name="packages"') && substr_count($html, '<h3>增强功能</h3>') === 1 && substr_count($html, '<form ') === 1 && substr_count($html, 'type="submit"') === 1, 'merged general settings');
        continue;
    }
    if (in_array($page, ['rules', 'channels'], true)) {
        $type = 'sms';
        $policy = \Chencongbao\SmsForwarderService\RuleManager::read();
        $sources = [];
        check(str_contains(view('sfs::rules', compact('page', 'policy', 'type', 'sources'))->render(), $name), 'view '.$page);

        continue;
    }
    $devices = DB::table('sfs_devices')->paginate(30);
    $rows = match ($page) {
        'sms','notification' => DB::table('sfs_messages')->where('type', $page)->paginate(30),'logs' => DB::table('sfs_logs')->paginate(30),default => $devices
    };
    $settings = DB::table('sfs_settings')->first();
    $preferences = collect();
    $url = Hub::url();
    $qr = null;
    check(str_contains(view('sfs::dashboard', compact('page', 'devices', 'rows', 'settings', 'preferences', 'url', 'qr'))->render(), $name), 'view '.$page);
}
require __DIR__.'/device-switch.php';
require __DIR__.'/device-apps.php';
require __DIR__.'/presence.php';
$again = $bind(10);
$id = $again->id;
$key = $again->secret;
if ($dir = getenv('SF_PREVIEW_DIR')) file_put_contents($dir.'/device-actions.html', $view([]));
$fpBefore = $row($again)->fingerprint;
$otherBefore = DB::table('sfs_logs')->where('device_id',$two->id)->count();
try {
    Dashboard::change('devices', ['action'=>'delete_device','id'=>$id,'stamp'=>-1], 'admin');
    throw new RuntimeException('stale deletion accepted');
} catch (HttpExceptionInterface $e) {
    check($e->getStatusCode()===409 && $row($again) && str_contains($view(['device'=>$id]),'A history'), 'stale deletion blocked');
}
DB::beginTransaction();
DB::table('sfs_devices')->where('id',$two->id)->update(['fingerprint'=>$fpBefore]);
Dashboard::change('devices', ['action'=>'delete_device','id'=>$id,'stamp'=>$row($again)->revision], 'admin');
check(DB::table('sfs_installations')->where('fingerprint',$fpBefore)->exists(), 'shared installation preserved');
DB::rollBack();
Dashboard::change('devices', ['action'=>'delete_device','id'=>$id,'stamp'=>$row($again)->revision], 'admin');
check(callApi('pulse',[])->status()===410 && callApi('heartbeat',[])->status()===410 && callApi('webhook',[])->status()===410, 'deleted device blocked');
check($row($again) === null && !DB::table('sfs_installations')->where('fingerprint',$fpBefore)->exists(), 'deleted device and installation absent');
Hub::audit('listener.failed',$id,'system');
foreach (['sfs_rules','sms_device_policies','sfs_device_apps','sfs_nonces','sfs_messages','sfs_diagnostics','sfs_run_logs','sfs_logs'] as $table) {
    check(!DB::table($table)->where('device_id',$id)->exists(), 'removed '.$table);
}
check(!str_contains($view([]),'data-device-id="'.$id.'"'), 'removed from device list');
check($row($two) && $otherBefore > 0 && DB::table('sfs_logs')->where('device_id',$two->id)->count()===$otherBefore, 'other device logs unchanged');
$replacement = $bind(10);
check($replacement->id!==$id && $row($replacement)->approval==='pending', 'new registration requires approval');

DB::table('sfs_run_logs')->update(['created_at'=>now()->subDays(31)]);
DB::table('sfs_diagnostics')->update(['created_at' => now()->subDays(31)]);
DB::table('sfs_messages')->update(['created_at' => now()->subDays(31)]);
(new Maintain)->handle();
check(!DB::table('sfs_diagnostics')->exists(), 'expired diagnostics removed');
check(!DB::table('sfs_run_logs')->where('created_at','<',now()->subDays(30))->exists(),'expired run logs removed');
check(DB::table('sfs_messages')->count() === 0 && DB::table('sfs_logs')->count() > 0, 'retention independent of current logs');
require __DIR__.'/android-identity.php';
foreach (array_reverse(glob(__DIR__.'/../database/migrations/*.php')) as $file) {
    (require $file)->down();
}
check(! Schema::hasTable('sms_device_policies') && ! Schema::hasTable('sms_forwarding_config'), 'rollback rule tables');
check(! Schema::hasTable('sfs_devices') && Schema::hasTable('admin_menu'), 'isolated schema rollback');
