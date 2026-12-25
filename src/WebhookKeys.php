<?php

namespace Chencongbao\SmsForwarderService;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class WebhookKeys
{
    // Called only while holding the authenticated device row lock. Never replace
    // an enrolled key until a new device session has been approved.
    public static function enroll(object $device, mixed $public): ?string
    {
        if (!is_string($public) || strlen($public)!==124) return null;
        $der = base64_decode($public,true);
        if (!$der || strlen($der)!==91 || base64_encode($der)!==$public) return null;
        $key = @openssl_pkey_get_public("-----BEGIN PUBLIC KEY-----\n".$public."\n-----END PUBLIC KEY-----\n");
        if (!$key || (openssl_pkey_get_details($key)['ec']['curve_name'] ?? null)!=='prime256v1') return null;
        if ($device->webhook_public === null) {
            DB::table('sfs_devices')->where('id',$device->id)->update(['webhook_public'=>$public]);
            Hub::audit('webhook.enroll',$device->id);
        } elseif (!hash_equals($device->webhook_public,$public)) {
            return null;
        }
        return hash('sha256',$der);
    }

    public function lookup(Request $request, string $device, string $channel)
    {
        $token = (string)config('sms-forwarder.webhook_lookup_token');
        abort_unless($request->isSecure() && strcasecmp($request->getSchemeAndHttpHost(),Hub::url())===0 &&
            strlen($token)>=32 && hash_equals($token,(string)$request->bearerToken()),403);
        abort_unless(Str::isUuid($device) && Str::isUuid($channel),404);
        $row = DB::table('sfs_devices')->where('id',$device)->where('status','active')
            ->where('approval','approved')->where('enabled',true)->whereNotNull('secret')
            ->whereNotNull('installation_hash')->whereNotNull('webhook_public')->first();
        abort_unless($row,404);
        $channels = DevicePolicy::read($device)['channels'] ?? [];
        foreach ($channels as $item) {
            if ($item['id']!==$channel || !$item['enabled'] || $item['provider']!=='webhook' ||
                ($item['execution'] ?? '')!=='phone' || empty($item['defaults']['device_signature'])) continue;
            return response()->json([
                'device'=>$device, 'channel'=>$channel, 'version'=>$item['settings_version'],
                'kid'=>hash('sha256',base64_decode($row->webhook_public,true)),
                'public'=>$row->webhook_public,
            ])->header('Cache-Control','no-store');
        }
        abort(404);
    }
}
