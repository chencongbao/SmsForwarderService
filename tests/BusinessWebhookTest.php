<?php
namespace Chencongbao\SmsForwarderService\Tests;

use Chencongbao\SmsForwarderService\{Dashboard,DeviceProfile,Events\FoneBizReceiptReceived,Install};
use Chencongbao\SmsForwarderService\Events\MessageReceived;
use Illuminate\Support\Facades\{DB,Crypt};
use Illuminate\Support\Str;
use PHPUnit\Framework\TestCase;

final class BusinessWebhookTest extends TestCase
{
    private string $id;
    private string $key;
    private array $data;
    protected function setUp(): void
    {
        parent::setUp();
        require __DIR__.'/bootstrap.php';
        require_once __DIR__.'/secure-client.php';
        $this->assertSame(':memory:',DB::connection()->getDatabaseName());
        foreach (glob(__DIR__.'/../database/migrations/*.php') as $file) (require $file)->up();
        DB::table('sfs_settings')->update(['url'=>'https://fixture.invalid']);
        $this->key=bin2hex(random_bytes(32));
        $this->id=(string) Str::uuid();
        DB::table('sfs_devices')->insert(['id'=>$this->id,'name'=>'test','status'=>'active','approval'=>'approved',
            'enabled'=>true,'installation_hash'=>hash('sha256','fixture'),'secret'=>Crypt::encryptString('v2:'.$this->key)]);
        DB::table('sms_forwarding_config')->update(['settings'=>json_encode(['general'=>['sms'=>true,'notification'=>true,
            'sms_sources'=>['00123'],'notification_sources'=>['test.wallet']]])]);
        DB::table('sfs_devices')->update(['revision'=>2]);
        $this->data=['type'=>'sms','message_id'=>(string) Str::uuid(),'revision'=>2,
            'received_at'=>time(),'source'=>'00123','slot'=>1,
            'content'=>'Transaction success for Rs 100.12 from **** on 2026-12-25 12:30:59 Remark: ****, RRN abc123456 Customer Care:**** KBL'];
    }

    private function post(string $op,array $data,?string $nonce=null,bool $bad=false)
    {
        return \secureTestRequest($this->id,$this->key,'https://fixture.invalid',$op,$data,$nonce,$bad);
    }

    private function notification(): array
    {
        $message = $this->data;
        $message['type'] = 'notification';
        $message['message_id'] = (string) Str::uuid();
        $message['source'] = 'test.wallet';
        unset($message['slot']);
        return $message;
    }

    private function sync(): array
    {
        $reply=$this->post('heartbeat',['accepted'=>2,'managed_version'=>8,'version'=>'test-managed8']);
        $this->assertSame(200,$reply->status());
        return $reply->getData(true);
    }

    public function test_webhook_rejection_alerts_are_isolated(): void
    {
        $this->sync();
        $alerts = [];
        app('events')->listen(\Chencongbao\SmsForwarderService\Events\WebhookRejected::class,
            function ($event) use (&$alerts) {
                $alerts[] = (array)$event;
                throw new \RuntimeException('notice unavailable');
            });
        $this->assertSame(401, $this->post('pulse', [], null, true)->status());
        $this->assertSame(200, $this->post('webhook', $this->data)->status());
        $this->assertSame([], $alerts);
        $this->assertSame(403, $this->post('webhook', ['source'=>'other'] + $this->data)->status());
        $this->assertSame(422, $this->post('webhook', ['unexpected'=>'private'] + $this->data)->status());
        $this->assertSame([
            ['status'=>403,'reason'=>'消息来源未授权'],
            ['status'=>422,'reason'=>'请求包含协议以外的字段'],
        ], $alerts);
    }

    public function test_every_encrypted_receipt_is_delivered_across_sources(): void
    {
        $cfg=$this->sync();
        $this->assertTrue($cfg['enabled']);
        $this->assertSame('forwarder-v1',$cfg['policy']['protocol']);
        $this->assertCount(2,$cfg['rules']);
        $this->assertSame([],array_column($cfg['rules'],'business'));
        $this->assertArrayNotHasKey('channels',$cfg['policy']);
        $this->assertArrayNotHasKey('channel_settings',$cfg);
        $messages = [];
        app('events')->listen(MessageReceived::class, function ($event) use (&$messages) {
            $messages[] = [$event, DB::transactionLevel()];
        });
        $events=[];
        app('events')->listen(FoneBizReceiptReceived::class,function($event)use(&$events){$events[]=$event;});
        $this->assertSame('received',$this->post('webhook',$this->data)->getData(true)['delivery']);
        foreach ([0,1,2,null] as $slot) {
            $copy=$this->data;
            if ($slot === null) unset($copy['slot']);
            else $copy['slot']=$slot;
            $this->assertSame('received',$this->post('webhook',$copy)->getData(true)['delivery']);
        }
        $notification=$this->notification();
        $this->assertSame('received',$this->post('webhook',$notification)->getData(true)['delivery']);
        $this->assertSame([], $events);
        $this->assertCount(6, $messages);
        foreach ($messages as [$event, $depth]) {
            $this->assertSame(0, $depth);
            $this->assertSame($this->id, $event->deviceId);
            $this->assertTrue(DB::table('sfs_messages')->where('message_id', $event->storageId)->exists());
            $this->assertArrayNotHasKey('fields', $event->message);
        }
        $this->assertSame($notification['message_id'], $messages[5][0]->message['message_id']);
        $this->assertSame(6,DB::table('sfs_messages')->count());
        $stored=DB::table('sfs_messages')->value('payload');
        $this->assertStringNotContainsString('abc123456',$stored);
        $this->assertArrayNotHasKey('fields',json_decode(Crypt::decryptString($stored),true));
    }

    public function test_log_metadata_and_body_for_sms_notifications_and_historical_logs(): void
    {
        $this->sync();
        $notification=$this->notification();
        $this->assertSame(200,$this->post('webhook',$notification)->status());
        $this->assertSame(200,$this->post('webhook',$this->data)->status());
        $rows=DB::table('sfs_messages');
        $encrypted=(clone $rows)->where('type','notification')->value('payload');
        $this->assertStringNotContainsString('Transaction success',$encrypted);
        $record=json_decode(Crypt::decryptString($encrypted),true);
        $this->assertSame($notification['content'],$record['content']);
        $this->assertSame($this->data['content'],json_decode(Crypt::decryptString((clone $rows)->where('type','sms')->value('payload')),true)['content']);
        $render=fn($type)=>\Chencongbao\SmsForwarderService\DeviceOverview::render(
            \Illuminate\Http\Request::create('/devices','GET',['device'=>$this->id,'type'=>$type]));
        foreach (['all','notification','sms'] as $type) {
            $html=$render($type);
            $this->assertStringContainsString('>应用</a>',$html);
            $this->assertStringContainsString('<thead><tr><th>接收时间</th><th>类型</th><th>来源</th></tr></thead>',$html);
            $this->assertSame($type === 'all' ? 2 : 1, substr_count($html, '<td colspan="3" class="sf-body">'.$notification['content'].'</td>'));
            $this->assertStringNotContainsString('@else',$html);
        }
        unset($record['content']);
        $record['fields']=['amount'=>'100.12','time'=>'2026-12-25 12:30:59','rrn'=>'abc123456'];
        $rows->where('type','notification')->update(['payload'=>Crypt::encryptString(json_encode($record))]);
        $this->assertStringNotContainsString('历史回执（按字段还原）',$render('notification'));
        $this->assertStringContainsString($notification['content'],$render('notification'));
    }

    public function test_forwarding_is_independent_of_business_format(): void
    {
        $this->sync();
        $received = [];
        app('events')->listen(MessageReceived::class, function ($event) use (&$received) {
            $received[] = $event->message['content'];
        });
        foreach ([$this->data, $this->notification()] as $message) {
            $message['content'] = 'Ordinary '.$message['type'].' message';
            $this->assertSame(200, $this->post('webhook', $message)->status());
            $payload = DB::table('sfs_messages')->latest('id')->value('payload');
            $this->assertStringNotContainsString($message['content'], $payload);
            $this->assertSame($message['content'], json_decode(Crypt::decryptString($payload), true)['content']);
        }
        $this->assertSame(['Ordinary sms message', 'Ordinary notification message'], $received);
        $this->assertSame(2, DB::table('sfs_messages')->count());
    }

    public function test_rejects_tampering_replay_disabled_and_unaccepted(): void
    {
        $this->assertSame(403,$this->post('webhook',$this->data)->status());
        $this->sync();
        $this->assertSame(401,$this->post('webhook',$this->data,null,true)->status());
        $nonce=(string)Str::uuid();
        $this->assertSame(200,$this->post('pulse',[],$nonce)->status());
        $this->assertSame(409,$this->post('webhook',$this->data,$nonce)->status());
        foreach ([['source'=>'other'],['revision'=>1]] as $bad)
            $this->assertSame(403,$this->post('webhook',array_replace_recursive($this->data,$bad))->status());
        foreach ([['content'=>''],['content'=>str_repeat('a',257)],['business'=>'other'],['content'=>['raw'=>'private']],
            ['content'=>['amount'=>'0.00']],['slot'=>'1'],['type'=>'notification'],
            ['content'=>['business'=>'unknown']],['fields'=>[]],['type'=>'other']] as $bad)
            $this->assertSame(422,$this->post('webhook',array_replace_recursive($this->data,$bad))->status());
        DB::table('sfs_devices')->update(['accepted'=>0]);
        $this->assertSame(403,$this->post('webhook',$this->data)->status());
        DB::table('sfs_devices')->update(['approval'=>'disabled']);
        $this->assertSame(403,$this->post('webhook',$this->data)->status());
        $this->assertTrue($this->sync()['updates']);
        $this->assertSame(0,DB::table('sfs_messages')->count());
    }

    public function test_global_receipt_scope_is_independent_of_source_list(): void
    {
        foreach ([[],['00123','00456']] as $numbers) {
            DB::table('sms_forwarding_config')->update(['settings'=>json_encode(['general'=>[
                'sms'=>true,'sms_sources'=>$numbers,'notification'=>true,'notification_sources'=>[]]])]);
            $cfg=$this->post('heartbeat',['accepted'=>2,'managed_version'=>8,'version'=>'test-managed8'])->getData(true);
            $this->assertSame(['mode'=>'sources'],$cfg['receipt_scope']);
            $this->assertSame($numbers,array_column($cfg['rules'],'source'));
        }
    }

    public function test_empty_sources_deny_independently(): void
    {
        $this->sync();
        foreach ([[[],['test.wallet'],['notification']], [['00123'],[],['sms']], [[],[],[]], [['123'],['other.wallet'],['sms','notification']]] as [$sms,$apps,$types]) {
            DB::table('sms_forwarding_config')->update(['settings'=>json_encode(['general'=>['sms'=>true,'notification'=>true,
                'sms_sources'=>$sms,'notification_sources'=>$apps]])]);
            $this->assertSame($types,array_column($this->sync()['rules'],'type'));
            if (!in_array('sms',$types,true)) $this->assertSame(403,$this->post('webhook',$this->data)->status());
            if (!in_array('notification',$types,true)) $this->assertSame(403,$this->post('webhook',
                $this->notification())->status());
        }
    }

    public function test_sources_save_and_validation(): void
    {
        $input=['action'=>'general','revision'=>1,'type'=>'sms','sms'=>true,'notification'=>true]
            + \Chencongbao\SmsForwarderService\GeneralSettings::DEFAULTS;
        foreach ([['sms_sources'=>['KBL']],['sms_sources'=>['*']],['notification_sources'=>['unknown.wallet']]] as $bad) {
            try {
                \Chencongbao\SmsForwarderService\RuleManager::save($bad+$input,1);
                $this->fail('Invalid source accepted');
            } catch (\Illuminate\Validation\ValidationException $e) {
                $this->assertSame(1,\Chencongbao\SmsForwarderService\RuleManager::read()['global_revision']);
            }
        }
        \Chencongbao\SmsForwarderService\RuleManager::save(['sms_sources'=>[],'notification_sources'=>[]]+$input,1);
        $this->assertSame([],$this->sync()['rules']);
    }

    public function test_old_clients_and_menus(): void
    {
        foreach ([6,7,9,'8',null] as $version) {
            $this->sync();
            $legacy=$this->post('heartbeat',['accepted'=>2,'managed_version'=>$version])->getData(true);
            $this->assertFalse($legacy['enabled']);
            $this->assertTrue($legacy['upgrade_required']);
            $this->assertTrue($legacy['updates']);
            $this->assertSame([],$legacy['rules']);
            $this->assertSame(403,$this->post('webhook',$this->data)->status());
        }
        $this->sync();
        DB::table('sfs_devices')->update(['version'=>'test-managed7']);
        $this->assertSame(403,$this->post('webhook',$this->data)->status());
        foreach (['rules','channels'] as $page) $this->assertArrayNotHasKey($page,Install::PAGES);
        $this->assertNotSame(200,$this->post('message',$this->data)->status());
    }
}
