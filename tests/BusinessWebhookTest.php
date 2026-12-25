<?php
namespace Chencongbao\SmsForwarderService\Tests;

use Chencongbao\SmsForwarderService\{Dashboard,DeviceProfile,Events\FoneBizReceiptReceived,Install};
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
        $this->bind('shop');
        $this->data=['type'=>'sms','message_id'=>(string) Str::uuid(),'revision'=>2,
            'received_at'=>time(),'content'=>['source'=>'00123','slot'=>1,'business'=>'fonebiz','event'=>'transaction_success','amount'=>'100.12',
            'currency'=>'NPR','time'=>'2026-12-25 12:30:59','rrn'=>'abc123456']];
    }

    private function bind(string $payee): void
    {
        $d=DB::table('sfs_devices')->first();
        Dashboard::change('devices',['id'=>$this->id,'action'=>'edit','stamp'=>DeviceProfile::stamp($d),
            'name'=>'test','slots'=>[['manual'=>''],['manual'=>'']],
            'fonebiz'=>['slot'=>'1','payee'=>$payee]],'admin:1');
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
        $message['content']['source'] = 'test.wallet';
        unset($message['content']['slot']);
        return $message;
    }

    private function sync(): array
    {
        $reply=$this->post('heartbeat',['accepted'=>2,'managed_version'=>7]);
        $this->assertSame(200,$reply->status());
        return $reply->getData(true);
    }

    public function test_encrypted_receipt_and_duplicate_across_sources(): void
    {
        $cfg=$this->sync();
        $this->assertTrue($cfg['enabled']);
        $this->assertCount(2,$cfg['rules']);
        $this->assertArrayNotHasKey('channels',$cfg['policy']);
        $this->assertArrayNotHasKey('channel_settings',$cfg);
        $events=[];
        app('events')->listen(FoneBizReceiptReceived::class,function($event)use(&$events){$events[]=$event;});
        $this->assertSame('received',$this->post('webhook',$this->data)->getData(true)['delivery']);
        $notification=$this->notification();
        $this->assertSame('duplicate',$this->post('webhook',$notification)->getData(true)['delivery']);
        $notification['content']['amount']='5.00';
        $this->assertSame(409,$this->post('webhook',$notification)->status());
        $this->assertCount(1,$events);
        $this->assertSame('shop',$events[0]->receipt['payee']);
        $this->assertSame(1,DB::table('sfs_messages')->count());
        $stored=DB::table('sfs_messages')->value('payload');
        $this->assertStringNotContainsString('abc123456',$stored);
        $this->assertSame('abc123456',json_decode(Crypt::decryptString($stored),true)['fields']['rrn']);
    }

    public function test_rejects_tampering_replay_disabled_and_unaccepted(): void
    {
        $this->assertSame(403,$this->post('webhook',$this->data)->status());
        $this->sync();
        $this->assertSame(401,$this->post('webhook',$this->data,null,true)->status());
        $nonce=(string)Str::uuid();
        $this->assertSame(200,$this->post('pulse',[],$nonce)->status());
        $this->assertSame(409,$this->post('webhook',$this->data,$nonce)->status());
        foreach ([['content'=>['slot'=>0]],['content'=>['source'=>'other']],['revision'=>1]] as $bad)
            $this->assertSame(403,$this->post('webhook',array_replace_recursive($this->data,$bad))->status());
        foreach ([['content'=>'private'],['business'=>'other'],['content'=>['raw'=>'private']],
            ['content'=>['amount'=>'0.00']],['content'=>['slot'=>'1']],['type'=>'notification'],
            ['content'=>['business'=>'unknown']],['source'=>'00123'],['type'=>'other']] as $bad)
            $this->assertSame(422,$this->post('webhook',array_replace_recursive($this->data,$bad))->status());
        $noSlot=$this->data;
        unset($noSlot['content']['slot']);
        $this->assertSame(422,$this->post('webhook',$noSlot)->status());
        $this->bind('shop2');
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
            $cfg=$this->post('heartbeat',['accepted'=>2,'managed_version'=>7,'global_receipts'=>true])->getData(true);
            $this->assertSame(['payee'=>'shop','slot'=>1],$cfg['receipt_scope']);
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
        $legacy=$this->post('heartbeat',['accepted'=>2,'managed_version'=>6])->getData(true);
        $this->assertFalse($legacy['enabled']);
        $this->assertTrue($legacy['upgrade_required']);
        $this->assertTrue($legacy['updates']);
        $this->assertSame([],$legacy['rules']);
        foreach (['rules','channels'] as $page) $this->assertArrayNotHasKey($page,Install::PAGES);
        $this->assertNotSame(200,$this->post('message',$this->data)->status());
    }
}
