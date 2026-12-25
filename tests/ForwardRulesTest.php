<?php

namespace Chencongbao\SmsForwarderService\Tests;

use Chencongbao\SmsForwarderService\Api;
use Chencongbao\SmsForwarderService\ChannelDelivery;
use Chencongbao\SmsForwarderService\ChannelOptions;
use Chencongbao\SmsForwarderService\ChannelPayload;
use Chencongbao\SmsForwarderService\DevicePolicy;
use Chencongbao\SmsForwarderService\ForwardChannel;
use Chencongbao\SmsForwarderService\ForwardRule;
use Chencongbao\SmsForwarderService\RuleManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\TestCase;

class ForwardRulesTest extends TestCase
{
    private string $id;

    private string $key;

    protected function setUp(): void
    {
        parent::setUp();
        require __DIR__.'/bootstrap.php';
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        foreach (glob(__DIR__.'/../database/migrations/*.php') as $migration) {
            (require $migration)->up();
        }
        DB::table('sfs_settings')->update(['url' => 'https://fixture.invalid']);
        $this->id = (string) Str::uuid();
        $this->key = bin2hex(random_bytes(32));
        DB::table('sfs_devices')->insert(['id' => $this->id, 'name' => '测试机', 'approval'=>'approved', 'enabled' => 1, 'status' => 'active', 'secret' => Crypt::encryptString('v2:'.$this->key)]);
    }

    public function test_device_overview_separates_devices_and_types(): void
    {
        $render = fn ($params) => \Chencongbao\SmsForwarderService\DeviceOverview::render(Request::create('/devices', 'GET', $params));
        $list = $render([]);
        $this->assertStringContainsString('测试机', $list);
        $this->assertStringNotContainsString('二维码', $list);
        $this->assertStringNotContainsString('系统设置', $list);
        $other = (string) Str::uuid();
        DB::table('sfs_devices')->insert(['id'=>$other,'name'=>'其他设备','status'=>'active']);
        foreach ([[$this->id,'sms','短信甲'],[$this->id,'notification','应用甲'],[$other,'sms','短信乙']] as [$id,$type,$text]) {
            DB::table('sfs_messages')->insert(['device_id'=>$id,'message_id'=>(string) Str::uuid(),'type'=>$type,
                'payload'=>Crypt::encryptString(json_encode(['source'=>'<test>', 'content'=>$text])), 'created_at'=>now()]);
        }
        $params = ['device'=>$this->id];
        $sms = $render($params);
        $this->assertStringContainsString('短信甲', $sms);
        $this->assertStringContainsString('&lt;test&gt;', $sms);
        $this->assertStringNotContainsString('短信乙', $sms);
        $this->assertStringNotContainsString('应用甲', $sms);
        $this->assertStringContainsString('应用甲', $render($params+['type'=>'notification']));
        $this->assertSame($sms, $render($params+['type'=>'call']));
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface::class);
        $render(['device'=>(string) Str::uuid()]);
    }

    public function test_dashboard_and_menu_require_a_super_admin(): void
    {
        $guard = new class
        {
            public bool $admin = false;

            public function guard($name)
            {
                return $this;
            }

            public function user()
            {
                return $this;
            }

            public function isAdministrator()
            {
                return $this->admin;
            }
        };
        app()->instance('auth', $guard);
        $menu = new class
        {
            public array $nodes = [];

            public function add($nodes, $priority)
            {
                $this->nodes = $nodes;
            }
        };
        app()->instance('admin.menu', $menu);
        event('admin:booted');
        $this->assertSame([], $menu->nodes);
        $page = (new \ReflectionClass(\Dcat\Admin\Layout\Content::class))->newInstanceWithoutConstructor();
        foreach (['rules', 'channels', 'config', 'devices', 'general', 'enhanced'] as $key) {
            try {
                (new \Chencongbao\SmsForwarderService\Dashboard)->show($page, $key);
                $this->fail('unexpected access');
            } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $error) {
                $this->assertSame(403, $error->getStatusCode());
            }
        }
        $guard->admin = true;
        event('admin:booted');
        $this->assertContains('sms-forwarder/channels', array_column($menu->nodes, 'uri'));
        $this->assertContains('sms-forwarder/general', array_column($menu->nodes, 'uri'));
        $this->assertNotContains('sms-forwarder/enhanced', array_column($menu->nodes, 'uri'));
        $this->assertNotContains('sms-forwarder/managed', array_column($menu->nodes, 'uri'));
    }

    public function test_unknown_bound_owner_is_denied_but_unowned_devices_work(): void
    {
        $this->assertSame(200, $this->api('heartbeat', ['accepted' => 0])->getStatusCode());
        DB::table('sfs_devices')->update(['owner_id' => 1]);
        $this->assertSame(401, $this->api('heartbeat', ['accepted' => 0])->getStatusCode());
    }

    public function test_device_preferences_keep_existing_host_fields_private(): void
    {
        DB::table('sms_device_policies')->insert(['device_id' => $this->id, 'admin_id' => 1, 'settings' => '{"host_only":"keep"}']);
        DevicePolicy::update($this->id, 1, ['heartbeat_minutes' => 20, 'retries' => 2], 1);
        $this->assertSame('keep', DevicePolicy::settings($this->id)['host_only']);
        $heartbeat = $this->api('heartbeat', ['accepted' => 0])->getData(true);
        $this->assertSame(60, $heartbeat['heartbeat_seconds']);
        $this->assertSame(2, $heartbeat['policy']['retries']);
        $this->assertArrayNotHasKey('host_only', $heartbeat['policy']);
        $this->assertSame(2, $heartbeat['revision']);
    }

    public function test_upgrade_preserves_existing_device_settings_and_approval(): void
    {
        DB::table('sms_device_policies')->insert(['device_id' => $this->id, 'admin_id' => 7, 'settings' => '{"retries":3}']);
        DB::table('sfs_devices')->where('id', $this->id)->update(['accepted' => 1]);
        $migration = require __DIR__.'/../database/migrations/2026_12_22_000002_create_device_settings.php';
        $migration->up();
        $this->assertSame(3, DevicePolicy::read($this->id)['retries']);
        $this->assertEquals(1, DB::table('sfs_devices')->value('accepted'));
    }

    private function sample(): array
    {
        return ['revision' => 1, 'type' => 'sms', 'enabled' => true, 'action' => 'save', 'name' => '提醒',
            'channels' => ['archive'], 'logic' => 'all', 'slot' => 0, 'mode' => 'and',
            'conditions' => [['field' => 'source', 'op' => 'eq', 'value' => 'SHOP'], ['field' => 'content', 'op' => 'regex', 'value' => 'ready [0-9]+']],
            'use_template' => true, 'template' => '{name} {slot} {content}', 'use_replace' => true, 'pattern' => '[0-9]+', 'replacement' => '***',
            'days' => [1], 'start' => '22:00', 'end' => '06:00'];
    }

    public function test_notification_picker_uses_only_scoped_inventory(): void
    {
        $apps=[['name'=>'A & B','package'=>'org.example.user','system'=>false],
            ['name'=>'System','package'=>'org.example.sys','system'=>true]];
        $inventory=Crypt::encryptString(json_encode($apps));
        DB::table('sfs_device_apps')->insert(['device_id'=>$this->id,'inventory'=>$inventory,'synced_at'=>now()]);
        $class=\Chencongbao\SmsForwarderService\DeviceApps::class;
        $global=['sync'=>true,'user_apps'=>true];
        $this->assertSame([], $class::notificationOptions([]));
        $options=$class::notificationOptions($global);
        $this->assertSame(['org.example.user'=>'A & B · org.example.user'],$options);
        $policy=RuleManager::read();
        $policy['sources']['notification']=['org.example.user','org.example.old'];
        $html=view('sfs::rules',['policy'=>$policy,'type'=>'notification','page'=>'rules','appOptions'=>$options])->render();
        $this->assertStringContainsString('class="sf-app-list"',$html);
        $this->assertStringContainsString('A &amp; B · org.example.user',$html);
        $this->assertSame(1,substr_count($html,'value="org.example.user"'));
        $this->assertStringContainsString('value="org.example.old" checked',$html);
        DB::table('sfs_device_apps')->update(['settings'=>json_encode(['sync'=>true,'system_apps'=>true])]);
        $this->assertSame(['org.example.sys'],array_keys($class::notificationOptions($global)));
        DB::table('sfs_devices')->update(['approval'=>'disabled']);
        $this->assertSame([], $class::notificationOptions($global));
    }

    public function test_device_app_override_is_sent_and_global_can_be_restored(): void
    {
        $class = \Chencongbao\SmsForwarderService\DeviceApps::class;
        $read = fn () => $this->api('heartbeat',['accepted'=>0,'enhanced_support'=>['preload','dismiss']])->getData(true);
        $save = function ($mode) use ($class) {
            preg_match('/name="stamp" value="([0-9a-f]+)"/', $class::render($this->id), $matches);
            $class::save(['id'=>$this->id, 'mode'=>$mode, 'stamp'=>$matches[1], 'sync'=>1,
                'preload'=>1, 'system_apps'=>1, 'dismiss'=>1, 'packages'=>'org.example.app'], 1);
        };
        $before = $read();
        $save('custom');
        $after = $read();
        $this->assertTrue($after['app_inventory']['system_apps']);
        $this->assertFalse($after['app_inventory']['user_apps']);
        $this->assertSame(['org.example.app'], $after['policy']['enhanced']['packages']);
        $this->assertSame($before['revision'], $after['revision']);
        $save('global');
        $this->assertSame($before['app_inventory'], $read()['app_inventory']);
    }

    public function test_enhanced_sync_is_independent_and_filtered(): void
    {
        $input = ['revision'=>0,'bluetooth'=>true,'gps'=>true,'sms_command'=>true,'proximity'=>true,
            'preload'=>true,'user_apps'=>true,'system_apps'=>false,'dismiss'=>true,'packages'=>'org.example.app'];
        $disabled = ['bluetooth','gps','sms_command','proximity'];
        $legacy = \Chencongbao\SmsForwarderService\EnhancedSettings::forClient($input, $disabled);
        foreach ($disabled as $key) $this->assertFalse($legacy[$key]);
        $class = \Chencongbao\SmsForwarderService\EnhancedSettings::class;
        $this->assertSame(1, $class::save($input, 1)['revision']);
        $this->assertSame(1, RuleManager::read()['global_revision']);
        $this->assertArrayNotHasKey('enhanced', $this->api('heartbeat',['accepted'=>0])->getData(true)['policy']);
        $cfg = $this->api('heartbeat',['accepted'=>0,'enhanced_support'=>['preload','proximity']])->getData(true);
        $this->assertSame(['proximity'=>false,'preload'=>true,'user_apps'=>true,'system_apps'=>false,'revision'=>1], $cfg['policy']['enhanced']);
        $full = $this->api('heartbeat',['accepted'=>0,'enhanced_support'=>$class::FEATURES])->getData(true);
        $this->assertSame(['org.example.app'], $full['policy']['enhanced']['packages']);
        foreach ($class::FEATURES as $feature) {
            $this->assertTrue($full['policy']['enhanced'][$feature]);
        }
        $this->assertSame($cfg['revision'], $full['revision']);
        $class::save(['revision'=>1,'dismiss'=>false, 'gps'=>false] + $input,1);
        $limited = $this->api('heartbeat',['accepted'=>0,'enhanced_support'=>['dismiss','gps']])->getData(true);
        $this->assertSame(['gps'=>false,'dismiss'=>false,'packages'=>[],'revision'=>2], $limited['policy']['enhanced']);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $class::save(['revision'=>2,'packages'=>'*'] + $input,1);
    }

    public function test_combined_settings_save(): void
    {
        $input = ['action'=>'general','revision'=>1,'type'=>'sms','timeout'=>30,
            'enhanced'=>['revision'=>0,
                'preload'=>false,'user_apps'=>true,'system_apps'=>false,'dismiss'=>true,'packages'=>'invalid']]
            + \Chencongbao\SmsForwarderService\GeneralSettings::DEFAULTS;
        $before = RuleManager::read();
        try {
            RuleManager::save($input, 1);
            $this->fail('Invalid package accepted');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertSame($before, RuleManager::read());
        }
        $input['enhanced']['packages'] = 'org.example.app';
        $this->assertSame(['revision'=>2,'enhanced_revision'=>1], RuleManager::save($input, 1));
        $this->assertSame(30, RuleManager::read()['general']['timeout']);
        $this->assertArrayNotHasKey('bluetooth', RuleManager::read()['enhanced']);
        $input['revision'] = 2;
        $input['enhanced']['revision'] = 1;
        $input['enhanced']['preload'] = true;
        $this->assertSame(['revision'=>2,'enhanced_revision'=>2], RuleManager::save($input, 1));
        $this->assertTrue(RuleManager::read()['enhanced']['preload']);
    }

    public function test_general_settings_sync_and_capability_gate(): void
    {
        $input = ['action'=>'general','revision'=>1,'type'=>'sms','sms'=>true,'timeout'=>60,'retries'=>2,
            'duplicate_seconds'=>120,'call'=>true,'call_types'=>[3]] + \Chencongbao\SmsForwarderService\GeneralSettings::DEFAULTS;
        RuleManager::save($input, 1);
        $this->assertSame(2, RuleManager::read()['global_revision']);
        $legacy = $this->api('heartbeat',['accepted'=>0,'managed_version'=>3])->getData(true);
        $this->assertFalse($legacy['enabled']);
        $this->assertTrue($legacy['upgrade_required']);
        $cfg = $this->api('heartbeat',['accepted'=>0,'managed_version'=>4])->getData(true);
        $this->assertTrue($cfg['enabled']);
        $this->assertSame(2, $cfg['policy']['retries']);
        $this->assertSame(60, $cfg['policy']['general']['timeout']);
        $this->assertSame([3], $cfg['policy']['general']['call_types']);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        RuleManager::save(['revision'=>2,'timeout'=>61]+$input,1);
    }

    public function test_legacy_quiet_hours_ignored_and_template_precedence(): void
    {
        $r=ForwardRule::parse(['days'=>[],'start'=>'00:00','end'=>'00:00']+$this->sample());
        $p=['zone'=>'UTC','forward'=>['sms'=>[$r]],'general'=>['sms'=>true,'start'=>'22:00','end'=>'06:00','use_template'=>true,'template'=>'G {content}']];
        $m=['type'=>'sms','slot'=>0,'source'=>'SHOP','content'=>'Ready 123','received_at'=>strtotime('2026-12-22 01:00 UTC')];
        $this->assertNotNull(ForwardRule::first($p,$m));
        $m['received_at']+=5*3600;
        $this->assertSame($r['template'],ForwardRule::first($p,$m)['template']);
        $p['forward']['sms'][0]['template']='';
        $this->assertSame('G {content}',ForwardRule::first($p,$m)['template']);
        $p['general']['sms']=false;
        $this->assertNull(ForwardRule::first($p,$m));
    }

    public function test_midnight_local_rules_and_template(): void
    {
        $r = ForwardRule::parse($this->sample());
        $m = ['type' => 'sms', 'slot' => 0, 'source' => 'SHOP', 'content' => 'Ready 123', 'received_at' => strtotime('2026-12-22 01:00 UTC')];
        $r['start'] = '22:00';
        $r['end'] = '06:00';
        $r['days'] = [1];
        $this->assertTrue(ForwardRule::matches($r, $m, 'UTC'));
        $m['received_at'] += 5 * 3600;
        $this->assertTrue(ForwardRule::matches($r, $m, 'UTC'));
        $this->assertSame('提醒 SIM-1 Ready ***', ForwardRule::render($r, $m, 'UTC'));
        foreach (['source' => 'OTHER', 'slot' => 1, 'content' => 'wrong'] as $k => $v) {
            $this->assertFalse(ForwardRule::matches($r, [$k => $v] + $m, 'UTC'));
        }
        $this->assertTrue(ForwardRule::matches(['mode' => 'or'] + $r, ['source' => 'OTHER'] + $m, 'UTC'));
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        ForwardRule::parse(['type' => 'call', 'mode' => 'all'] + $this->sample());
    }

    private function api(string $op, array $data)
    {
        require_once __DIR__.'/secure-client.php';
        return \secureTestRequest($this->id,$this->key,'https://fixture.invalid',$op,$data);
    }

    public function test_global_channel_secrets_are_write_only(): void
    {
        $input = ['execution'=>'phone','provider'=>'webhook','defaults'=>[]] + $this->sample();
        $private = ['webServer'=>'https://example.invalid/test?token=sample-only'];
        $saved = ForwardChannel::parse(['protected_fields'=>$private]+$input,null);
        $this->assertStringNotContainsString('sample-only', json_encode($saved));
        $again = ForwardChannel::parse(['protected_fields'=>[]]+$input,$saved);
        $this->assertSame($private,json_decode(Crypt::decryptString($again['sealed']),true));
        $renamed = ForwardChannel::parse(['name'=>'New label','protected_fields'=>[]]+$input,$saved);
        $this->assertSame($saved['settings_version'],$renamed['settings_version']);
        $changed = ForwardChannel::parse(['protected_fields'=>['webServer'=>'https://other.invalid/new']]+$input,$renamed);
        $this->assertNotSame($renamed['settings_version'],$changed['settings_version']);
        $this->assertArrayNotHasKey('sealed',ForwardChannel::summaries(['channels'=>[$again]])[0]);
        foreach ([['clear_fields'=>['webServer']], ['defaults'=>['device_signature'=>false]], ['defaults'=>['method'=>0]],
            ['protected_fields'=>['webServer'=>'https://demo.invalid','Secret'=>'old']],
            ['protected_fields'=>['headers'=>'{}']], ['protected_fields'=>['webServer'=>'http://demo.invalid']],
            ['protected_fields'=>['webServer'=>'https://user:pass@demo.invalid']],
            ['execution'=>'server','target'=>'https://demo.invalid']] as $bad) {
            try {
                ForwardChannel::parse($bad+$input,$again);
                $this->fail('Legacy or invalid Webhook accepted');
            } catch (\Illuminate\Validation\ValidationException $e) { $this->assertNotEmpty($e->errors()); }
        }
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        ForwardChannel::parse(['protected_fields'=>['pwd'=>'wrong-provider']]+$input,null);
    }

    public function test_legacy_webhooks_are_disabled_until_reconfigured(): void
    {
        $old = ['provider'=>'webhook','id'=>(string)Str::uuid(),'name'=>'obsolete','enabled'=>true,
            'target'=>'https://old.invalid/secret','credentials'=>'unused'];
        $table = DB::table('sms_forwarding_config')->where('id',1);
        $table->update(['settings'=>json_encode(['channels'=>[$old]])]);
        $inactive = RuleManager::read()['channels'][0];
        $this->assertFalse($inactive['enabled']);
        $this->assertStringNotContainsString('old.invalid',json_encode(ForwardChannel::summaries(['channels'=>[$inactive]])));
        try {
            RuleManager::save(['action'=>'channel_toggle','id'=>$old['id']]+$this->sample(),1);
            $this->fail('Legacy webhook toggle was accepted');
        } catch (\Illuminate\Validation\ValidationException $e) { $this->assertArrayHasKey('channel',$e->errors()); }
        RuleManager::save(['action'=>'channel_save','id'=>$old['id'],'provider'=>'webhook','execution'=>'phone',
            'defaults'=>[], 'protected_fields'=>['webServer'=>'https://new.invalid/hook']]+$this->sample(),1);
        $new = RuleManager::read()['channels'][0];
        $this->assertTrue(\Chencongbao\SmsForwarderService\PhoneChannel::signedWebhook($new));
        $this->assertSame($old['id'],$new['id']);
        $this->assertArrayNotHasKey('credentials',$new);
    }

    public function test_signed_phone_webhook_key_lifecycle(): void
    {
        $url='https://receiver.invalid/hook';
        RuleManager::save(['action'=>'channel_save','provider'=>'webhook','execution'=>'phone',
            'defaults'=>[], 'protected_fields'=>['webServer'=>$url]]+$this->sample(),1);
        DB::table('sfs_devices')->update(['installation_hash'=>hash('sha256','fixture')]);
        $input=['accepted'=>0,'managed_version'=>5,'channel_settings'=>true];
        $legacy=$this->api('heartbeat',$input)->getData(true);
        $ch=$legacy['policy']['channels'][0];
        $this->assertTrue($ch['defaults']['device_signature']);
        $this->assertEmpty($legacy['channel_settings']);
        $this->assertEmpty($this->api('heartbeat',$input+['webhook_public'=>'bad'])->getData(true)['channel_settings']);
        $pair=fn()=>openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_EC,'curve_name'=>'prime256v1']);
        $encode=fn($key)=>preg_replace('/-----[^-]+-----|\s/','',openssl_pkey_get_details($key)['key']);
        $public=$encode($pair());
        $this->assertEmpty($this->api('heartbeat',$input+['webhook_public'=>$public])->getData(true)['channel_settings']);
        $input['webhook_protocol']='LP-WEBHOOK-1';
        $signed=$input+['webhook_public'=>$public];
        $cfg=$this->api('heartbeat',$signed)->getData(true);
        $this->assertSame(hash('sha256',base64_decode($public)),$cfg['webhook_kid']);
        $this->assertSame($url,$cfg['channel_settings'][$ch['id']]['webServer']);
        $this->assertEmpty($this->api('heartbeat',$input+['webhook_public'=>$encode($pair())])->getData(true)['channel_settings']);
        $token=bin2hex(random_bytes(32));
        config(['sms-forwarder.webhook_lookup_token'=>$token]);
        $lookup=function($auth)use($ch){
            $request=Request::create('https://fixture.invalid/api/sms-forwarder/v1/webhook-key/'.$this->id.'/'.$ch['id'],
                'GET',[],[],[],['HTTP_AUTHORIZATION'=>'Bearer '.$auth]);
            try {
                return (new \Chencongbao\SmsForwarderService\WebhookKeys)->lookup($request,$this->id,$ch['id'])->getData(true);
            } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
                return $e->getStatusCode();
            }
        };
        $this->assertSame(403,$lookup('bad'));
        $this->assertSame($public,$lookup($token)['public']);
        $this->assertSame($ch['settings_version'],$lookup($token)['version']);
        DB::table('sfs_devices')->update(['approval'=>'disabled']);
        $this->assertSame(404,$lookup($token));
        DB::table('sfs_devices')->update(['approval'=>'approved']);
        DB::table('sfs_devices')->update(['enabled'=>false]);
        $this->assertSame(404,$lookup($token));
        DB::table('sfs_devices')->update(['enabled'=>true]);
        $this->assertSame(200,$this->api('logout',[])->status());
        $this->assertSame(404,$lookup($token));
        $this->assertNull(DB::table('sfs_devices')->value('webhook_public'));
    }

    public function test_global_channel_settings_require_signed_bound_login(): void
    {
        $private = ['webServer'=>'https://example.invalid/test?token=fixture-key'];
        RuleManager::save(['action'=>'channel_save','execution'=>'phone','provider'=>'gotify',
            'defaults'=>[], 'protected_fields'=>$private]+$this->sample(),1);
        $input = ['accepted'=>0,'managed_version'=>5,'channel_settings'=>true];
        $this->assertArrayNotHasKey('channel_settings',$this->api('heartbeat',$input)->getData(true));
        app()->instance(\Chencongbao\SmsForwarderService\DeviceOwner::class, new class implements \Chencongbao\SmsForwarderService\DeviceOwner {
            public function lockName(int $id): ?string { return 'fixture'; }
            public function active(int $id): bool { return $id === 42; }
        });
        DB::table('sfs_devices')->where('id',$this->id)->update(['installation_hash'=>hash('sha256','fixture')]);
        $cfg=$this->api('heartbeat',$input)->getData(true);
        $id=$cfg['policy']['channels'][0]['id'];
        $this->assertSame($private,$cfg['channel_settings'][$id]);
        $this->assertSame(array_keys($private),$cfg['policy']['channels'][0]['configured']);
        $this->assertStringNotContainsString('fixture-key',json_encode($cfg['policy']));
        $this->assertArrayNotHasKey('channel_settings',$this->api('heartbeat',['accepted'=>0])->getData(true));
        RuleManager::save(['action'=>'channel_toggle','id'=>$id,'revision'=>2]+$this->sample(),1);
        $this->assertEmpty($this->api('heartbeat',$input)->getData(true)['channel_settings']);
        DB::table('sfs_devices')->where('id',$this->id)->update(['owner_id'=>43]);
        $this->assertSame(401,$this->api('heartbeat',$input)->getStatusCode());
    }

    public function test_phone_channels_are_never_sent_by_server(): void
    {
        $sample = $this->sample();
        $revision = 1;
        $items = \Chencongbao\SmsForwarderService\ChannelForms::definitions();
        $this->assertCount(16,$items);
        foreach ($items as $key=>$schema) {
            $defaults = [];
            foreach ($schema['fields'] as $field) {
                $name = $field['key'];
                if ($name === 'heading' || in_array($name,\Chencongbao\SmsForwarderService\PhoneChannel::PRIVATE_FIELDS,true)) continue;
                $defaults[$name] = match($field['kind'] ?? 'et') {
                    'rg','sp'=>$field['initial'] ?? 0, 'sb'=>false, default=>'1',
                };
            }
            $result=RuleManager::save(['action'=>'channel_save','revision'=>$revision,'execution'=>'phone',
                'provider'=>$key,'defaults'=>$defaults]+($key==='webhook'?['protected_fields'=>['webServer'=>'https://fixture.invalid']]:[])+$sample,1);
            $this->assertSame(++$revision,$result['revision']);
        }
        $old=$this->api('heartbeat',['accepted'=>0,'managed_version'=>4])->getData(true);
        $this->assertTrue($old['upgrade_required']);
        $this->assertFalse($old['enabled']);
        $config=$this->api('heartbeat',['accepted'=>0,'managed_version'=>5])->getData(true);
        $this->assertTrue($config['enabled']);
        $policy=$config['policy'];
        $this->assertCount(16,$policy['channels']);
        foreach ($policy['channels'] as $channel) {
            $this->assertSame('phone',$channel['execution']);
            $this->assertArrayNotHasKey('credentials',$channel);
            $this->assertTrue(ForwardChannel::local($policy,['channels'=>[$channel['id']]]));
        }
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        ForwardChannel::parse(['execution'=>'phone','provider'=>'email','defaults'=>['pwd'=>'not-a-real-password']]+$sample,null);
    }

    public function test_save_sync_deliver_once(): void
    {
        $sample = $this->sample();
        RuleManager::save(['action' => 'sources', 'sources' => 'SHOP'] + $sample, 1);
        RuleManager::save(['action' => 'channel_save', 'revision' => 2, 'provider' => 'gotify', 'target' => 'https://fixture.invalid/messages', 'key' => 'test-token'] + $sample, 1);
        $policy = DevicePolicy::read($this->id);
        $this->assertStringNotContainsString('test-token', json_encode($policy));
        $cid = $policy['channels'][0]['id'];
        RuleManager::save(['revision' => 3, 'channels' => [$cid]] + $sample, 1);
        $legacy = $this->api('heartbeat', ['accepted' => 0, 'managed_version' => 1])->getData(true);
        $this->assertFalse($legacy['enabled']);
        $config = $this->api('heartbeat', ['accepted' => 4, 'managed_version' => 2])->getData(true);
        $this->assertSame(4, $config['revision']);
        $this->assertArrayNotHasKey('credentials', $config['policy']['channels'][0]);
        if (getenv('SF_PREVIEW_DIR')) {
            file_put_contents(getenv('SF_PREVIEW_DIR').'/sync.json', json_encode($config, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        }
        $rule = $config['policy']['forward']['sms'][0];
        $message = ['type' => 'sms', 'revision' => 4, 'message_id' => (string) Str::uuid(), 'slot' => 0, 'source' => 'SHOP', 'content' => 'Ready 123',
            'rule_id' => $rule['id'], 'received_at' => strtotime('2026-12-22 06:00 UTC')];
        $fake = new class extends ChannelDelivery
        {
            public array $sent = [];

            protected function request(string $url, ?array $data, array $headers = [], bool $form = false, string $method = 'POST', string $expected = ''): array
            {
                $this->sent[] = $data;

                return ['id'=>1];
            }
        };
        app()->instance(ChannelDelivery::class, $fake);
        foreach (['source' => 'OTHER', 'type' => 'call', 'slot' => 1, 'revision' => 3, 'rule_id' => 'other'] as $k => $v) {
            $this->assertSame(403, $this->api('message', [$k => $v] + $message)->getStatusCode());
        }
        $this->assertSame('sent', $this->api('message', $message)->getData(true)['delivery']);
        $this->assertSame('duplicate', $this->api('message', $message)->getData(true)['delivery']);
        $this->assertSame([['title' => '提醒', 'message' => '提醒 SIM-1 Ready ***']], $fake->sent);
        $this->assertSame(1, DB::table('sfs_messages')->count());
        RuleManager::save(['action' => 'delete', 'id' => $rule['id'], 'revision' => 4] + $sample, 1);
        $this->assertNull(ForwardRule::first(DevicePolicy::read($this->id), $message));
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        RuleManager::save($sample, 1);
    }

    public function test_optional_sms_preset_never_matches_until_selected(): void
    {
        foreach ([null, '', 'none'] as $preset) {
            $rule=ForwardRule::parse(['preset'=>$preset,'mode'=>'all','slot'=>-1]+$this->sample());
            $this->assertSame('none',$rule['preset']);
            $this->assertSame('', $rule['pattern']);
            foreach (['', 'ready 123', "备注\n123"] as $content) {
                $this->assertFalse(ForwardRule::matches($rule,compact('content')+['type'=>'sms','source'=>'SHOP'],'UTC'));
            }
        }
        RuleManager::save(['preset'=>'none','sources'=>'SHOP']+$this->sample(),1);
        $sync=$this->api('heartbeat',['accepted'=>0,'managed_version'=>5])->getData(true);
        $this->assertSame($rule['conditions'],$sync['policy']['forward']['sms'][0]['conditions']);
    }

    public function test_receipt_is_scoped_to_one_device_source_and_slot(): void
    {
        RuleManager::save(['action'=>'channel_save','execution'=>'phone','provider'=>'webhook','defaults'=>[],
            'protected_fields'=>['webServer'=>'https://example.invalid/receipt']] + $this->sample(),1);
        $channel=RuleManager::read()['channels'][0]['id'];
        $input=['revision'=>2,'channels'=>[$channel],'preset'=>'kbl_receipt','payee'=>'shop-01',
            'receipt_device'=>$this->id,'sources'=>'KBL','receipt_source'=>'KBL'] + $this->sample();
        RuleManager::save($input,1);
        $policy=RuleManager::read();
        $device=DB::table('sfs_devices')->first();
        $html=view('sfs::rules',['page'=>'rules','type'=>'sms','policy'=>$policy,'sources'=>['KBL'],'receiptDevices'=>[$device]])->render();
        $this->assertStringContainsString('name="receipt_device"',$html);
        $this->assertStringContainsString('value="'.$this->id.'"',$html);
        $this->assertStringContainsString('shop-01',$html);
        foreach ([['payee'=>''],['receipt_device'=>(string) Str::uuid()],['receipt_source'=>'OTHER'],['channels'=>['archive']],[]] as $bad) {
            try {
                RuleManager::save($bad+['revision'=>3]+$input,1);
                $this->fail('Invalid or duplicate receipt binding accepted');
            } catch (\Illuminate\Validation\ValidationException $e) {
                $this->assertSame(3,RuleManager::read()['global_revision']);
            }
        }
        $sync=static fn ($v)=>\Chencongbao\SmsForwarderService\Forwarding::heartbeat($device,['managed_version'=>$v],$policy,collect());
        $this->assertFalse($sync(5)['enabled']);
        $rule=$sync(6)['policy']['forward']['sms'][0];
        $this->assertSame('shop-01',$rule['payee']);
        $m=['type'=>'sms','slot'=>0,'source'=>'KBL','received_at'=>time(),
            'content'=>'Transaction success for Rs 100.12 from 970****442 on 2026-12-21 09:27:18 Remark: 123123, RRN 51825991rp8J Customer Care:01-5970499 KBL'];
        $this->assertTrue(ForwardRule::matches($rule,$m,'UTC'));
        $this->assertSame(['event'=>'transaction_success','payee'=>'shop-01','amount'=>'100.12','currency'=>'NPR',
            'time'=>'2026-12-21 09:27:18','rrn'=>'51825991rp8J'],json_decode(ForwardRule::render($rule,$m,'UTC'),true));
        $this->assertFalse(ForwardRule::matches($rule,['content'=>str_replace('09:27','29:27',$m['content'])]+$m,'UTC'));
        $this->assertFalse(ForwardRule::matches($rule,['source'=>'OTHER']+$m,'UTC'));
        $this->assertFalse(ForwardRule::matches($rule,['slot'=>1]+$m,'UTC'));
        $device->id=(string) Str::uuid();
        $policy['sources']=[];
        $other=\Chencongbao\SmsForwarderService\Forwarding::heartbeat($device,['managed_version'=>6],$policy,collect());
        $this->assertSame([],$other['policy']['forward']['sms']);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        ForwardRule::parse(['slot'=>-1]+$input);
    }

    public function test_kbl_sms_preset_matches_and_renders_only_transaction_fields(): void
    {
        $input=['preset'=>'kbl_success','slot'=>-1,'sources'=>'KBL']+$this->sample();
        RuleManager::save($input,1);
        $cfg=$this->api('heartbeat',['accepted'=>0,'managed_version'=>5])->getData(true);
        $rule=$cfg['policy']['forward']['sms'][0];
        $this->assertSame('kbl_success',$rule['preset']);
        $text='Transaction success for Rs 100.12 from 970****442 on 2026-12-21 09:27:18 Remark: 123123, RRN 51825991rp8J Customer Care:01-5970499 KBL';
        $m=['type'=>'sms','source'=>'KBL','content'=>$text,'received_at'=>time()];
        $this->assertTrue(ForwardRule::matches($rule,$m,'UTC'));
        $this->assertSame("银行：KBL\n状态：交易成功\n金额：Rs 100.12\n时间：2026-12-21 09:27:18\n备注：123123\nRRN：51825991rp8J",ForwardRule::render($rule,$m,'UTC'));
        foreach (['OTP 123456',$text.' extra',str_replace('success','failed',$text),str_replace('KBL','ABC',$text),str_replace('123123','note',$text)] as $invalid) {
            $this->assertFalse(ForwardRule::matches($rule,['content'=>$invalid]+$m,'UTC'));
        }
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        ForwardRule::parse(['type'=>'notification']+$input);
    }

    public function test_admin_forms_render(): void
    {
        $devices = DB::table('sfs_devices')->get();
        $device = $devices->first();
        $sources = ['SHOP'];
        RuleManager::save($this->sample(), 1);
        RuleManager::save(['revision' => 2, 'action' => 'channel_save', 'provider' => 'webhook', 'execution'=>'phone', 'defaults'=>[], 'name' => '运营通知', 'protected_fields'=>['webServer'=>'https://example.invalid/never-render-this-value']] + $this->sample(), 1);
        RuleManager::save(['revision' => 3, 'action' => 'channel_save', 'provider' => 'email', 'enabled' => false, 'name' => '邮件提醒', 'target' => 'test@example.com'] + $this->sample(), 1);
        $policy = DevicePolicy::read($this->id);
        foreach (['channels', 'rules'] as $page) {
            foreach (['sms', 'notification', 'call'] as $type) {
                $html = view('sfs::rules', compact('device', 'devices', 'sources', 'policy', 'page', 'type'))->render();
                if ($page === 'rules' && $type !== 'call') {
                    $this->assertStringNotContainsString('type=call', $html);
                    $this->assertStringContainsString('type=sms', $html);
                    $this->assertStringContainsString('type=notification', $html);
                }
                $this->assertSame($page === 'rules' && $type === 'sms', str_contains($html, 'name="preset"'));
                $this->assertSame($page === 'rules' && $type === 'sms', str_contains($html, 'value="none">默认不匹配</option>'));
                $this->assertStringNotContainsString('自定义匹配', $html);
                $this->assertSame($page === 'rules' && $type !== 'call', str_contains($html, 'id="sf-rule-sources"'));
                $this->assertSame($page === 'channels', str_contains($html, 'id="sf-picker"'));
                if ($page === 'channels') {
                    $this->assertStringContainsString('已启用<small>1</small>', $html);
                    $this->assertStringContainsString('已禁用<small>1</small>', $html);
                    $this->assertStringContainsString('data-state="enabled"', $html);
                    $this->assertMatchesRegularExpression('/data-state="disabled"\s+hidden/', $html);
                    $this->assertSame(count(ForwardChannel::PROVIDERS), substr_count($html, 'data-act="choose"'));
                    $this->assertStringNotContainsString('<select name="provider"', $html);
                }
                if ($page === 'channels') {
                    $this->assertSame(16, substr_count($html, 'data:image/webp;base64,'));
                    $this->assertStringContainsString('请选择发送通道类型', $html);
                    $this->assertStringContainsString('<dialog id="sf-native"', $html);
                    $this->assertStringNotContainsString('<dialog id="sf-hook"', $html);
                    $this->assertStringContainsString('ECDSA P-256',$html);
                    $this->assertSame(['webServer'],array_column(\Chencongbao\SmsForwarderService\ChannelForms::definitions()['webhook']['fields'],'key'));
                    $this->assertStringNotContainsString('id="sf-dialog"', $html);
                } else {
                    $this->assertStringNotContainsString('启用自定义模版', $html);
                    $this->assertStringNotContainsString('启用正则替换内容', $html);
                    foreach (['添加转发规则','启用该条转发规则','丢弃','保存','测试'] as $caption) {
                        $this->assertStringContainsString($caption, $html);
                    }
                    preg_match_all('/name="match_field" value="([^"]+)"/', $html, $matches);
                    $this->assertSame($type==='sms' ? [] : ['all', ...array_keys(ForwardRule::FIELDS[$type]), 'multi'], $matches[1]);
                    $this->assertSame($type!=='sms', str_contains($html, 'aria-label="匹配字段"'));
                    $this->assertSame($type !== 'notification', str_contains($html, 'type="radio" name="slot"'));
                    $this->assertStringContainsString('<dialog id="sf-dialog"', $html);
                }
                $this->assertStringNotContainsString('允许的短信发件人', $html);
                $this->assertStringNotContainsString('sf-sources', $html);
                $this->assertStringNotContainsString('允许的应用包名', $html);
                $this->assertStringNotContainsString('切换设备', $html);
                $this->assertStringNotContainsString('执行策略', $html);
                $this->assertStringNotContainsString('sms-forwarder/managed', $html);
                $this->assertStringContainsString($page === 'rules' ? '添加'.ForwardRule::TYPES[$type].'规则' : '新增通道', $html);
                $this->assertStringNotContainsString('@json(', $html);
                $this->assertStringNotContainsString('never-render-this-value', $html);
                $this->assertStringNotContainsString($policy['channels'][0]['sealed'], $html);
                if (getenv('SF_PREVIEW_DIR')) {
                    file_put_contents(getenv('SF_PREVIEW_DIR')."/$page-$type.html", $html);
                }
            }
        }
    }

    public function test_channel_isolation_and_rule_changes(): void
    {
        $base = $this->sample();
        RuleManager::save(['action' => 'channel_save', 'provider' => 'email', 'target' => 'test@example.invalid'] + $base, 1);
        $cid = DevicePolicy::read($this->id)['channels'][0]['id'];
        RuleManager::save(['revision' => 2, 'channels' => [$cid]] + $base, 1);
        $id = DevicePolicy::read($this->id)['forward']['sms'][0]['id'];
        foreach ([
            ['action' => 'channel_delete', 'id' => $cid],
            ['action' => 'save', 'channels' => [(string) Str::uuid()]],
            ['action' => 'save', 'channels' => ['local', $cid]],
            ['action' => 'channel_save', 'provider' => 'webhook', 'target' => 'http://localhost'],
            ['action' => 'save', 'pattern' => '('],
        ] as $invalid) {
            try {
                RuleManager::save($invalid + ['revision' => 3] + $base, 1);
                $this->fail('应当拒绝无效配置');
            } catch (\Illuminate\Validation\ValidationException $e) {
                $this->assertNotEmpty($e->errors());
            }
        }
        foreach (['copy', 'down', 'toggle', 'up', 'delete'] as $i => $action) {
            RuleManager::save(compact('id', 'action') + ['revision' => $i + 3] + $base, 1);
        }
        $policy = DevicePolicy::read($this->id);
        $this->assertCount(1, $policy['forward']['sms']);
        $this->assertFalse($policy['forward']['sms'][0]['enabled']);
        RuleManager::save(['action' => 'reset', 'revision' => 8] + $base, 1);
        RuleManager::save(['action' => 'channel_delete', 'id' => $cid, 'revision' => 9] + $base, 1);
        $this->assertSame([], DevicePolicy::read($this->id)['channels']);
        $this->assertArrayNotHasKey('forward', DevicePolicy::read($this->id));
    }

    public function test_dispatch_order_and_disabled_channels(): void
    {
        DB::table('sfs_devices')->update(['accepted' => 1]);
        $delivery = new class extends ChannelDelivery
        {
            public array $visited = [];

            protected function send(array $c, string $title, string $body): void
            {
                $this->visited[] = $c['id'];
                if ($c['id'] === 'b') {
                    throw new \RuntimeException('mock failure');
                }
            }
        };
        $policy = ['zone' => 'UTC', 'channels' => array_map(fn ($id) => ['id' => $id, 'provider'=>'gotify','enabled' => $id !== 'x'], ['a', 'b', 'c', 'x'])];
        $r = ForwardRule::parse($this->sample());
        $message = ['received_at' => 1700000000, 'revision' => 1, 'content' => 'test'];
        foreach ([
            ['all', ['a', 'b', 'c'], ['a', 'b', 'c'], false],
            ['success', ['b', 'a', 'c'], ['b', 'a'], true],
            ['failure', ['a', 'b', 'c'], ['a', 'b'], false],
            ['success', ['x', 'c'], ['c'], true],
        ] as [$logic,$channels,$expected,$status]) {
            $delivery->visited = [];
            $this->assertSame($status, $delivery->deliver($this->id, $policy, compact('channels', 'logic') + $r, $message));
            $this->assertSame($expected, $delivery->visited);
        }
    }

    public function test_application_and_local_call_policy(): void
    {
        $sample = $this->sample();
        $call = ['type' => 'call', 'channels' => ['local'], 'conditions' => [['field' => 'call_type', 'op' => 'eq', 'value' => '未接']],
            'start' => '00:00', 'end' => '00:00', 'days' => [1], 'slot' => -1] + $sample;
        RuleManager::save($call, 1);
        $app = ['type' => 'notification', 'revision' => 2, 'conditions' => [['field' => 'title', 'op' => 'has', 'value' => '发货']]] + $sample;
        RuleManager::save($app, 1);
        $policy = DevicePolicy::read($this->id);
        $this->assertSame('local', ForwardRule::first($policy, ['type' => 'call', 'call_type' => '未接', 'received_at' => strtotime('2026-12-22 06:00 UTC')])['channels'][0]);
        $this->assertNotNull(ForwardRule::first($policy, ['type' => 'call', 'call_type' => '未接', 'received_at' => strtotime('2026-12-21 06:00 UTC')]));
        $this->assertSame(-1, ForwardRule::first($policy, ['type' => 'notification', 'title' => '发货通知', 'received_at' => strtotime('2026-12-22 06:00 UTC')])['slot']);
        $this->assertSame(403, $this->api('message', ['type' => 'call', 'revision' => 3, 'content' => 'test', 'source' => '123'])->getStatusCode());
        $this->assertSame(0, DB::table('sfs_messages')->count());
    }

    public function test_provider_envelopes_without_network(): void
    {
        $sender = new class extends ChannelDelivery
        {
            public array $requests = [];

            public function simulate(array $c): void
            {
                $this->send($c, '测试', '模拟消息');
            }

            protected function request(string $url, ?array $data, array $headers = [], bool $form = false, string $method = 'POST', string $expected = ''): array
            {
                $this->requests[] = compact('url', 'data', 'form', 'method', 'expected');

                return ['accessToken' => 'test', 'access_token' => 'test', 'tenant_access_token' => 'test',
                    'processQueryKey' => 'test', 'code' => str_contains($url, 'pushplus') || str_contains($url, '/push') ? 200 : 0,
                    'errcode' => 0, 'ok' => true, 'id' => 1];
            }
        };
        foreach (ForwardChannel::PROVIDERS as $p => $schema) {
            if ($p==='webhook') {
                try {
                    ForwardChannel::parse(['provider'=>$p,'target'=>'https://example.invalid']+$this->sample(),null);
                    $this->fail('unsigned delivery allowed');
                } catch (\Illuminate\Validation\ValidationException $e) { $this->assertArrayHasKey('execution',$e->errors()); }
                continue;
            }
            $target = match ($p) {
                'sms' => '+1234567890','scheme' => 'https://example.invalid/?text={content}','socket' => 'example.invalid:443',
                'email' => 'demo@example.invalid','bark','gotify' => 'https://example.invalid','telegram' => '-123',
                default => 'test',
            };
            $channel = ForwardChannel::parse(['provider' => $p, 'name' => 'test', 'target' => $target, 'enabled' => true,
                'key' => $p === 'telegram' ? '123:mock' : 'mock', 'secret' => 'test', 'agent' => 1], null);
            $this->assertSame($p, $channel['provider']);
            $input = match ($p) {
                'sms' => ['sim' => '2', 'offline' => true],'scheme' => ['encode' => 'base64'],
                'socket' => ['packet' => 'text', 'suffix' => 'crlf'],'email' => ['alias' => '发件人', 'subject' => '主题 {title}'],
                'telegram' => ['thread' => '32', 'format' => 'HTML'], 'ding' => ['users' => 'alice,bob'], 'ding_app' => ['format' => 'markdown'],
                'wework' => ['all' => true], 'wework_app' => ['party' => '12,34'], 'feishu' => ['format' => 'interactive'],
                'feishu_app' => ['receive' => 'chat_id'], 'bark' => ['badge' => '0'], 'gotify' => ['priority' => '7'],
                'serverchan' => ['channel' => '1,3'], 'pushplus' => ['template' => 'markdown', 'ttl' => '45'],
            };
            $channel['options'] = ChannelOptions::parse($p, $input);
            $this->assertEquals($input, $channel['options']);
            $this->assertNotEmpty(ChannelOptions::description($channel));
            if ($p === 'socket') {
                $this->assertSame("模拟消息\r\n", ChannelPayload::packet($channel['options'], 'test', '模拟消息'));
            }
            if (in_array($p, ['sms', 'scheme', 'email', 'socket'])) {
                continue;
            }
            $sender->requests = [];
            $sender->simulate($channel);
            $this->assertNotEmpty($sender->requests);
            $last = end($sender->requests);
            $d = $last['data'];
            match ($p) {
                'telegram' => $this->assertSame([32, 'HTML'], [$d['message_thread_id'], $d['parse_mode']]),
                'ding' => $this->assertSame(['alice', 'bob'], $d['at']['atUserIds']),
                'ding_app' => $this->assertSame('sampleMarkdown', $d['msgKey']),
                'wework' => $this->assertSame(['@all'], $d['text']['mentioned_list']),
                'wework_app' => $this->assertSame('12|34', $d['toparty']),
                'feishu' => $this->assertSame('markdown', $d['card']['elements'][0]['tag']),
                'feishu_app' => $this->assertStringEndsWith('receive_id_type=chat_id', $last['url']),
                'bark' => $this->assertSame(0, $d['badge']),
                'gotify' => $this->assertSame(7, $d['priority']),
                'serverchan' => $this->assertSame('1|3', $d['channel']),
                'pushplus' => $this->assertGreaterThan(time() * 1000, $d['timestamp']),
            };
        }
    }

    public function test_sms_recipient_choices_require_explicit_phone_support(): void
    {
        $input = ['action' => 'channel_save', 'revision' => 1, 'type' => 'sms', 'provider' => 'sms', 'name' => '本机选择',
            'target' => '{sender}, +123456789,{sender}', 'enabled' => true];
        RuleManager::save($input, 1);
        $old = $this->api('heartbeat', ['accepted' => 0, 'managed_version' => 2])->getData(true);
        $this->assertFalse($old['enabled']);
        $this->assertTrue($old['upgrade_required']);
        $updated = $this->api('heartbeat', ['accepted' => 0, 'managed_version' => 3])->getData(true);
        $this->assertSame('{sender},+123456789', $updated['policy']['channels'][0]['target']);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        ForwardChannel::parse(['target' => '{sender},SHOP'] + $input, null);
    }

    public function test_channel_options_revoke_authorization_and_exclude_credentials(): void
    {
        $input = ['action' => 'channel_save', 'type' => 'sms', 'provider' => 'telegram', 'target' => '-111', 'enabled' => true,
            'name' => '测试', 'key' => '123:mock', 'options' => ['thread' => '28']];
        RuleManager::save(['revision' => 1] + $input, 1);
        $config = $this->api('heartbeat', ['accepted' => 0, 'managed_version' => 3])->getData(true);
        $channel = $config['policy']['channels'][0];
        $this->assertStringContainsString('话题 ID 28', $channel['details']);
        $this->assertStringNotContainsString('123:mock', json_encode($config));
        $this->assertTrue($this->api('heartbeat', ['accepted' => 0, 'managed_version' => 2])->getData(true)['upgrade_required']);
        DB::table('sfs_devices')->update(['accepted' => 2]);
        RuleManager::save(['revision' => 2, 'id' => $channel['id'], 'options' => ['thread' => '32'], 'key' => ''] + $input, 1);
        $this->assertEquals(0, DB::table('sfs_devices')->value('accepted'));
        $this->assertSame('32', RuleManager::read()['channels'][0]['options']['thread']);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        ChannelOptions::parse('telegram', ['priority' => '1']);
    }

    public function test_inline_sources_save_sync_and_clear_independently(): void
    {
        RuleManager::save(['sources'=>" SHOP\nSHOP\n"] + $this->sample(), 1);
        RuleManager::save(['type'=>'notification','mode'=>'all','revision'=>2,'sources'=>'com.example.test'] + $this->sample(), 1);
        $sync=$this->api('heartbeat',['accepted'=>0,'managed_version'=>5])->getData(true);
        $this->assertSame(3,$sync['revision']);
        $this->assertCount(2,$sync['rules']);
        $this->assertEquals(['sms'=>'SHOP','notification'=>'com.example.test'],array_column($sync['rules'],'source','type'));
        $before=RuleManager::read();
        foreach (['sms'=>'SHOP','notification'=>'com.example.test'] as $type=>$source) {
            $html=view('sfs::rules',['page'=>'rules','policy'=>$before,'type'=>$type,'sources'=>[$source]])->render();
            $this->assertStringContainsString($type==='sms' ? '>'.$source.'</textarea>' : 'value="'.$source.'" checked', $html);
        }
        try {
            RuleManager::save(['revision'=>3,'sources'=>'*'] + $this->sample(),1);
            $this->fail('Wildcard accepted');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertSame($before,RuleManager::read());
        }
        RuleManager::save(['revision'=>3,'id'=>$before['forward']['sms'][0]['id'],'sources'=>null] + $this->sample(),1);
        $sync=$this->api('heartbeat',['accepted'=>0,'managed_version'=>5])->getData(true);
        $this->assertSame([['type'=>'notification','source'=>'com.example.test']],$sync['rules']);
    }

    public function test_sms_without_global_sources_keeps_device_source_restrictions(): void
    {
        DB::table('sfs_rules')->insert(['device_id' => $this->id, 'type' => 'sms', 'source' => 'SHOP']);
        RuleManager::save(['mode' => 'all', 'slot' => -1] + $this->sample(), 1);
        $sync = $this->api('heartbeat', ['accepted' => 2, 'managed_version' => 2])->getData(true);
        $this->assertSame([['type' => 'sms', 'source' => 'SHOP']], $sync['rules']);
        $message = ['type' => 'sms', 'revision' => 2, 'message_id' => (string) Str::uuid(), 'content' => 'Ready 123',
            'received_at' => time(), 'rule_id' => $sync['policy']['forward']['sms'][0]['id']];
        $this->assertSame(403, $this->api('message', ['source' => 'OTHER'] + $message)->getStatusCode());
        $this->assertSame(200, $this->api('message', ['source' => 'SHOP'] + $message)->getStatusCode());
    }

    public function test_one_configuration_for_existing_and_new_devices_with_isolated_categories(): void
    {
        $a = $this->sample();
        $old = $this->id;
        $this->id = (string) Str::uuid();
        DB::table('sfs_devices')->update(['accepted' => 1]);
        RuleManager::save(['type' => 'call', 'channels' => ['local'], 'mode' => 'all', 'enabled' => false] + $a, 1);
        $this->assertEquals(1, DB::table('sfs_devices')->value('accepted'));
        $this->assertEquals(1, DB::table('sfs_devices')->value('revision'));
        RuleManager::save(['revision' => 2, 'action' => 'sources', 'sources' => 'SHOP'] + $a, 1);
        RuleManager::save(['revision' => 3] + $a, 1);
        RuleManager::save(['revision' => 4, 'type' => 'notification', 'mode' => 'all'] + $a, 1);
        DB::table('sfs_devices')->insert(['id' => $this->id, 'name' => '新手机', 'approval'=>'approved','enabled' => false, 'status' => 'active', 'secret' => Crypt::encryptString('v2:'.$this->key)]);
        $sync = $this->api('heartbeat', ['accepted' => 0, 'managed_version' => 2])->getData(true);
        $this->assertFalse($sync['enabled']);
        $this->assertSame(5, $sync['policy']['global_revision']);
        $this->assertSame('SHOP', $sync['rules'][0]['source']);
        $this->assertEquals(DevicePolicy::read($old)['forward'], $sync['policy']['forward']);
        foreach (['sms', 'call', 'notification'] as $type) {
            $this->assertCount(1, $sync['policy']['forward'][$type]);
        }
        RuleManager::save(['action' => 'reset', 'type' => 'call', 'revision' => 5] + $a, 1);
        $this->assertArrayNotHasKey('call', RuleManager::read()['forward']);
        $this->assertCount(2, RuleManager::read()['forward']);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        RuleManager::save(['device_id' => $old, 'revision' => 6] + $a, 1);
    }

    public function test_approval_required_and_revocable(): void
    {
        $device = DB::table('sfs_devices')->where('id',$this->id);
        $device->update(['approval'=>'pending']);
        foreach (['authorize','disable','authorize'] as $action) {
            $row = $device->first();
            if ($row->approval !== 'approved') {
                foreach (['heartbeat','pulse'] as $op) {
                    $response = $this->api($op,['channel_settings'=>true])->getData(true);
                    $this->assertSame($row->approval,$response['approval']);
                    $this->assertFalse($response['enabled']);
                    $this->assertArrayNotHasKey('channel_settings',$response);
                    $this->assertArrayNotHasKey('policy',$response);
                }
                $runtime = ['sms'=>true,'phone'=>true,'numbers'=>null,'listener'=>false,'connected'=>false,
                    'posting'=>true,'battery'=>true,'service'=>true,'revision'=>1,'accepted'=>0,
                    'queue'=>1,'sms_state'=>'off','app_state'=>'off'];
                $this->assertSame(200,$this->api('runtime',$runtime)->getStatusCode());
                $event = ['id'=>(string)Str::uuid(),'kind'=>'open','detail'=>'','at'=>time()];
                $this->assertSame(1,$this->api('runlog',['events'=>[$event]])->getData()->accepted);
                $this->assertSame(403,$this->api('apps',[])->getStatusCode());
                foreach (['message','diagnostics'] as $op) {
                    $this->assertSame(403,$this->api($op,[])->getStatusCode(),$op);
                }
            }
            \Chencongbao\SmsForwarderService\Dashboard::change('devices',[
                'action'=>$action,'id'=>$this->id,'stamp'=>$row->revision
            ],'admin');
            $this->assertSame(0,(int)$device->value('accepted'));
            $this->assertSame($action==='authorize',(bool)$device->value('enabled'));
            $this->assertSame($action==='authorize'?'approved':'disabled',
                $this->api('heartbeat',['accepted'=>0])->getData(true)['approval']);
        }
    }
}
