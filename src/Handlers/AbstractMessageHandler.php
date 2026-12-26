<?php

namespace Chencongbao\SmsForwarderService\Handlers;

use Chencongbao\SmsForwarderService\{Hub, MessageDispatcher};
use Illuminate\Support\Facades\{Crypt, DB};
use Chencongbao\SmsForwarderService\Events\MessageReceived;
use Ramsey\Uuid\Uuid;

abstract class AbstractMessageHandler
{
    abstract public function subscriptions(array $general): array;
    abstract protected function validateContent(string $content): void;

    // Hub authenticates and decrypts the request while holding the device row lock.
    final public function handle(object $device, array $policy, array $data): array
    {
        abort_unless($device->status === 'active' && $device->approval === 'approved' && $device->enabled
            && $device->installation_hash && (int)$device->accepted === (int)$device->revision
            && ($data['revision'] ?? null) === (int)$device->revision, 403);
        $schema = [
            'type'=>'required|in:sms,notification',
            'message_id'=>'required|uuid', 'revision'=>'required|integer|min:1',
            'source'=>'required|string|max:160', 'slot'=>'required|integer|min:-1',
            'received_at'=>'required|integer|min:1', 'content'=>'required|string|max:256',
        ];
        abort_if(array_diff_key($data, $schema), 422);
        $a = Hub::validate($data, $schema);
        abort_unless(is_int($a['received_at']) && $a['received_at'] <= time()+300, 422);
        $binding = collect(MessageDispatcher::subscriptions($device,$policy))->first(
            static fn ($b) => $b['type'] === $a['type']
                && $b['source'] === $a['source']);
        abort_unless($binding, 403);
        $this->validateContent($a['content']);
        // Each authenticated delivery gets a separate storage ID, even for the same RRN.
        $key = ['device_id'=>$device->id, 'message_id'=>Uuid::uuid4()->toString()];
        DB::table('sfs_messages')->insert($key + ['type'=>$a['type'], 'created_at'=>now(),
            'payload'=>Crypt::encryptString(json_encode($a, JSON_THROW_ON_ERROR))]);
        Hub::audit('received.'.$a['type'], $device->id);
        return [['delivery'=>'received'], new MessageReceived($device->id, $key['message_id'], $a)];
    }
}
