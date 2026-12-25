<?php

namespace Chencongbao\SmsForwarderService\Handlers;

use Chencongbao\SmsForwarderService\{Hub, MessageDispatcher};
use Illuminate\Support\Facades\{Crypt, DB};
use Ramsey\Uuid\Uuid;

abstract class AbstractMessageHandler
{
    abstract public function subscriptions(array $profile, array $general): array;
    abstract protected function normalize(array $fields): array;
    abstract protected function reference(array $fields): string;
    abstract protected function event(string $deviceId, array $record): object;

    // Hub authenticates and decrypts the request while holding the device row lock.
    final public function handle(object $device, array $policy, array $data): array
    {
        abort_unless($device->status === 'active' && $device->approval === 'approved' && $device->enabled
            && $device->installation_hash && (int)$device->accepted === (int)$device->revision
            && ($data['revision'] ?? null) === (int)$device->revision, 403);
        $schema = [
            'business'=>'required|string', 'type'=>'required|in:sms,notification',
            'message_id'=>'required|uuid', 'revision'=>'required|integer|min:1',
            'source'=>'required|string|max:160', 'slot'=>'required|integer|between:-1,1',
            'received_at'=>'required|integer|min:1', 'fields'=>'required|array',
        ];
        abort_if(array_diff_key($data, $schema), 422);
        $a = Hub::validate($data, $schema);
        abort_unless(is_int($a['received_at']) && $a['received_at'] <= time()+300, 422);
        $binding = collect(MessageDispatcher::subscriptions($device,$policy))->first(
            static fn ($b) => $b['business'] === $a['business'] && $b['type'] === $a['type']
                && $b['source'] === $a['source'] && $b['slot'] === $a['slot']);
        abort_unless($binding, 403);
        $a['fields'] = $this->normalize($a['fields']);
        $a['payee'] = $binding['payee'];
        // Same receipt via SMS, notification or retry has one storage key per device.
        $id = Uuid::uuid5($device->id, json_encode([$a['business'],$a['payee'],$this->reference($a['fields'])], JSON_THROW_ON_ERROR))->toString();
        $key = ['device_id'=>$device->id, 'message_id'=>$id];
        $existing = DB::table('sfs_messages')->where($key)->value('payload');
        if ($existing !== null) {
            $old = json_decode(Crypt::decryptString($existing), true, 32, JSON_THROW_ON_ERROR);
            abort_unless(($old['fields'] ?? null) === $a['fields'], 409);
            return [['delivery'=>'duplicate'], null];
        }
        DB::table('sfs_messages')->insert($key + ['type'=>$a['type'], 'created_at'=>now(),
            'payload'=>Crypt::encryptString(json_encode($a, JSON_THROW_ON_ERROR))]);
        Hub::audit('received.'.$a['business'], $device->id);
        return [['delivery'=>'received'], $this->event($device->id,$a)];
    }
}
