<?php

namespace Chencongbao\SmsForwarderService;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class Hub
{
    public static function systemName(): string
    {
        $name = strip_tags((string) config('admin-base.brand_logo'));
        return mb_substr(trim(preg_replace('/\s+/u', ' ', $name) ?? ''), 0, 128);
    }

    private static function configStamp(object $device, array $policy, array $enhanced): string
    {
        return hash('sha256', json_encode([
            'versions-v1', self::systemName(), $device->revision, $device->enabled, $device->name, $policy['global_revision'], $enhanced,
        ], JSON_THROW_ON_ERROR));
    }

    public static function audit(string $action, ?string $id = null, string $actor = 'device'): void
    {
        // A delivery or event callback may finish after the device has been removed.
        DB::transaction(function () use ($action, $id, $actor) {
            if ($id && !DB::table('sfs_devices')->where('id', $id)->lockForUpdate()->first()) {
                return;
            }
            if ($id && in_array($action, ['offline','recovered','logout','owner.switched'],true)) {
                RunLog::system($id,$action);
            }
            DB::table('sfs_logs')->insert(['action' => $action, 'device_id' => $id, 'actor' => $actor, 'created_at' => now()]);
        });
    }

    public static function url(): string
    {
        return rtrim(DB::table('sfs_settings')->where('id', 1)->value('url') ?: config('sms-forwarder.url') ?? '', '/');
    }

    public static function notify(object $event): void
    {
        try {
            event($event);
        } catch (\Throwable $e) {
            self::audit('listener.failed', $event->deviceId, 'system');
        }
    }

    public static function validate(array $data, array $rules): array
    {
        $v = Validator::make($data, $rules);
        abort_if($v->fails(), 422, 'Invalid fields: '.implode(',', array_keys($v->errors()->toArray())));

        return $v->validated();
    }

    public static function signed(string $op, string $body, string $id, string $timestamp, string $nonce, string $signature): array
    {
        abort_unless(in_array($op, ['heartbeat', 'message', 'pulse', 'logout', 'apps', 'diagnostics', 'runtime', 'runlog', 'update'], true) && Str::isUuid($id) && Str::isUuid($nonce) && ctype_digit($timestamp) && abs(time() - (int) $timestamp) <= 300, 401);
        $root = null;
        $aad = implode("\n", ['POST', '/api/sms-forwarder/v1/'.$op, $id, $timestamp, $nonce]);
        $outcome = DB::transaction(function () use ($op, $body, $id, $timestamp, $nonce, $signature, $aad, &$root) {
            $d = DB::table('sfs_devices')->where('id', $id)->lockForUpdate()->first();
            abort_if(!$d || $d->status === 'deleted', 410);
            abort_unless($d->secret, 401);
            $secret = Crypt::decryptString($d->secret);
            abort_unless(str_starts_with($secret,'v2:'),401);
            $canonical = $aad."\n".hash('sha256',$body);
            $root = hex2bin(substr($secret,3));
            $secret = DeviceTransport::key($root,'signature');
            abort_unless(hash_equals(hash_hmac('sha256',$canonical,$secret),$signature),401);
            $envelope = json_decode($body,true);
            abort_unless(is_array($envelope),422);
            $body = DeviceTransport::open($root,$envelope,$aad);
            abort_if(strlen($body)>($op==='apps' ? 1048576 : 65536),413);
            abort_unless(DB::table('sfs_nonces')->insertOrIgnore(['device_id' => $id, 'nonce' => $nonce, 'created_at' => now()]), 409);
            abort_unless($d->status === 'active', 403);
            $column = config('sms-forwarder.owner_column');
            abort_if($column && isset($d->{$column}),401);
            $data = json_decode($body, true);
            abort_unless(is_array($data), 422);
            if ($op === 'logout') {
                abort_unless($d->installation_hash, 403);
                DB::table('sfs_devices')->where('id', $id)->update([
                    'online' => false, 'webhook_public'=>null, 'secret' => null, 'accepted' => 0, 'updated_at' => now(),
                ]);
                self::audit('logout', $id);
                return [['status' => 'logged_out'], null];
            }
            $approval = $d->approval ?? 'pending';
            if ($op === 'update') {
                return [$data, null];
            }
            if ($op === 'runlog') {
                return [RunLog::receive($id,$data), null];
            }
            if ($op === 'runtime') {
                DeviceStatus::receive($id, $data);
                RunLog::permissions($d,$data);
                return [['ok'=>true], null];
            }
            if ($op === 'apps') {
                return [DeviceApps::receive($id, $data), null];
            }
            if ($approval !== 'approved') {
                abort_unless(in_array($op, ['heartbeat', 'pulse'], true), 403);
                $basic = self::validate(array_intersect_key($data, array_flip(['version','battery','network'])), [
                    'battery'=>'nullable|integer|between:0,100', 'version'=>'nullable|string|max:64', 'network'=>'nullable|string|max:32',
                ]);
                $profile = DeviceProfile::sync($d, array_intersect_key($data,array_flip(['model','cards'])));
                $scope = DeviceApps::effective($id, RuleManager::read()['enhanced'] ?? []);
                $online = Presence::touch($d, $basic + $profile + ['accepted'=>0]);
                return [['status'=>'active', 'approval'=>$approval, 'enabled'=>false, 'revision'=>(int)$d->revision,
                    'heartbeat_seconds'=>60, 'updates'=>true, 'runtime_status'=>true, 'run_log'=>true,
                    'device_profile'=>true, 'app_inventory'=>DeviceApps::scope($id,$scope),
                    'config_stamp'=>'blocked-'.$approval.'-'.hash('sha256',self::systemName())], $online ? new Events\DeviceOnline($id) : null];
            }
            if ($op === 'diagnostics') {
                return [ForwardDiagnostics::receive($d, $data), null];
            }
            if ($op === 'pulse') {
                $policy = RuleManager::read();
                $enhanced = DeviceApps::effective($id, $policy['enhanced'] ?? []);
                return [['ok' => true, 'config_stamp' => self::configStamp($d, $policy, $enhanced)], Presence::touch($d) ? new Events\DeviceOnline($id) : null];
            }
            $policy = DevicePolicy::read($id);
            $rules = DB::table('sfs_rules')->where('device_id', $id)->get(['type', 'source']);
            if ($op === 'heartbeat') {
                $a = self::validate($data, ['battery' => 'nullable|integer|min:0|max:100', 'network' => 'nullable|string|max:32', 'version' => 'nullable|string|max:64', 'sims' => 'sometimes|array|max:4', 'sims.*' => 'array:slot,carrier', 'sims.*.slot' => 'required|integer|between:0,3', 'sims.*.carrier' => 'nullable|string|max:64', 'accepted' => 'required|integer|min:0']);
                $a['sims'] = json_encode($a['sims'] ?? []);
                $enhanced = DeviceApps::effective($id, $policy['enhanced'] ?? []);
                if ($enhanced) $policy['enhanced'] = $enhanced;
                $config = Forwarding::heartbeat($d, $data, $policy, $rules);
                $a += DeviceProfile::sync($d, $data);
                $config['config_stamp'] = self::configStamp($d, $policy, $enhanced);
                if (($data['channel_settings'] ?? false) === true && $d->installation_hash) {
                    // Earlier clients could still issue unsigned channel tests.
                    $kid = ($data['webhook_protocol'] ?? null) === 'LP-WEBHOOK-1'
                        ? WebhookKeys::enroll($d,$data['webhook_public'] ?? null) : null;
                    if ($kid !== null) $config['webhook_kid'] = $kid;
                    $config['channel_settings'] = PhoneChannel::forBoundPhone($policy['channels'] ?? [], $kid !== null);
                }
                $config['approval'] = 'approved';
                $config['device_profile'] = true;
                $config['diagnostics'] = true;
                $config['runtime_status'] = true;
                $config['run_log'] = true;
                $config['updates'] = true;
                $config['app_inventory'] = DeviceApps::scope($id, $enhanced);
                $a['accepted'] = $config['enabled'] && (int) $a['accepted'] === (int) $d->revision ? $d->revision : 0;
                return [$config, Presence::touch($d, $a) ? new Events\DeviceOnline($id) : null];
            }
            abort_unless(in_array($data['type'] ?? null, ['sms', 'notification'], true), 403);
            $a = self::validate($data, ['message_id' => 'required|uuid', 'type' => 'required|in:sms,notification', 'source' => 'required|string|max:160', 'content' => 'required|string|max:8192', 'received_at' => 'required|integer|min:1', 'slot' => 'nullable|integer|between:-1,3', 'title' => 'nullable|string|max:256', 'revision' => 'required|integer']);
            abort_unless($d->enabled && (int) $d->accepted === (int) $d->revision && (int) $a['revision'] === (int) $d->revision && $rules->contains(fn ($r) => $r->type === $a['type'] && $r->source === $a['source']), 403);
            $matched = Forwarding::matchMessage($d, $policy, $data);
            $mid = $a['message_id'];
            $key = ['device_id' => $id, 'message_id' => $mid];
            if (DB::table('sfs_messages')->where($key)->exists()) {
                return [['duplicate' => true, 'delivery' => 'duplicate'], null];
            }
            DB::table('sfs_messages')->insert($key + ['type' => $a['type'], 'payload' => Crypt::encryptString(json_encode($a, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)), 'created_at' => now()]);
            self::audit('received.'.$a['type'], $id);
            $class = $a['type'] === 'sms' ? Events\SmsReceived::class : Events\NotificationReceived::class;

            return [['duplicate' => false], new $class($id, $mid, $a), isset($matched['id']) ? [$policy, $matched, $data] : null, $a];
        }, 3);
        [$result,$event] = $outcome;
        // Only contact the distribution service after authentication and commit.
        if ($op === 'update') {
            $result = Versions::check($id, $result);
        }
        if ($event) {
            self::notify($event);
        }

        // Never send inside the retried database transaction.
        if (isset($outcome[2])) {
            try {
                $sent = app(ChannelDelivery::class)->deliver($id, ...$outcome[2]);
            } catch (\Throwable $e) {
                $sent = false;
            }
            $result['delivery'] = $sent ? 'sent' : 'failed';
            if ($sent && $outcome[2][1]['channels'] === ['archive']) $result['archived'] = true;
            // Preserve the original validated fields. Never retry delivery for a log write failure.
            $record = $outcome[3];
            $record['delivery'] = $sent && $outcome[2][1]['channels'] === ['archive']
                ? 'archived' : $result['delivery'];
            try {
                DB::table('sfs_messages')->where('device_id', $id)->where('message_id', $record['message_id'])
                    ->update(['payload' => Crypt::encryptString(json_encode($record, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE))]);
            } catch (\Throwable $e) {
                error_log('SmsForwarderService: could not persist delivery status');
            }
        }

        if ($op === 'heartbeat') {
            $result['ADMIN_LOGO'] = self::systemName();
        }
        return DeviceTransport::seal($root,$result,$aad);
    }
}
