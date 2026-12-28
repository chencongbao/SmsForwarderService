<?php

namespace Chencongbao\SmsForwarderService;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Contracts\Encryption\DecryptException;

final class DeviceTransport
{
    // Server authentication is provided by HTTPS. Only public values and a
    // short-lived server-encrypted ticket are returned before key confirmation.
    public static function register(array $data): array
    {
        abort_unless(DB::table('sfs_settings')->where('id',1)->value('registration'),403);
        if (isset($data['public'])) {
            $der = is_string($data['public']) ? base64_decode($data['public'],true) : false;
            abort_unless($der && strlen($der)===91,422);
            $peer = @openssl_pkey_get_public("-----BEGIN PUBLIC KEY-----\n".base64_encode($der)."\n-----END PUBLIC KEY-----\n");
            abort_unless($peer && (openssl_pkey_get_details($peer)['ec']['curve_name'] ?? '')==='prime256v1',422);
            $private = openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_EC,'curve_name'=>'prime256v1']);
            $shared = @openssl_pkey_derive($peer,$private);
            abort_unless(is_string($shared) && strlen($shared)===32,422);
            $public = preg_replace('/-----[^-]+-----|\s/','',openssl_pkey_get_details($private)['key']);
            $salt = random_bytes(32);
            $ticket = Crypt::encryptString(json_encode([
                'exp'=>time()+120, 'nonce'=>(string)Str::uuid(), 'origin'=>Hub::url(),
                'root'=>bin2hex(hash_hkdf('sha256',$shared,32,'sfs2/root',$salt)),
            ],JSON_THROW_ON_ERROR));
            return ['public'=>$public,'salt'=>base64_encode($salt),'ticket'=>$ticket];
        }
        abort_unless(is_string($data['ticket'] ?? null) && strlen($data['ticket'])<=4096,422);
        try {
            $ticket = json_decode(Crypt::decryptString($data['ticket']),true);
        } catch (DecryptException $e) {
            abort(401);
        }
        abort_unless(($ticket['exp'] ?? 0)>=time() && $ticket['origin']===Hub::url() && isset($ticket['root'],$ticket['nonce']),401);
        $root = hex2bin($ticket['root']);
        $aad = "register\n".$data['ticket'];
        $payload = json_decode(self::open($root,$data,$aad),true);
        abort_unless(is_array($payload),422);
        $fields = Hub::validate($payload,['installation'=>'required|string|regex:/^[a-f0-9]{64}$/D','model'=>'required|string|max:48',
            'android_hash'=>'sometimes|string|regex:/^[a-f0-9]{64}$/D']);
        return DB::transaction(function () use ($fields,$ticket,$root,$aad) {
            $android = $fields['android_hash'] ?? null;
            $fp = hash('sha256','sfs-install:'.$fields['installation']);
            $key = hash('sha256','sfs2:'.$fields['installation']);
            // 同一标识的并发注册串行处理。安装密钥独立于 Android ID。
            $lock = $android ?? $fp;
            DB::table('sfs_installations')->insertOrIgnore(['fingerprint'=>$lock]);
            DB::table('sfs_installations')->where('fingerprint',$lock)->lockForUpdate()->first();
            $old = DB::table('sfs_devices')->where('installation_hash',$key)->lockForUpdate()->first();
            if ($android !== null) {
                $match = DB::table('sfs_devices')->where('fingerprint',$android)->lockForUpdate()->first();
                abort_if($old && !in_array($old->fingerprint, [null, $fp, $android], true),409);
                abort_if($match && $old && $match->id !== $old->id,409);
                if ($match && !$old) {
                    $old = $match;
                }
            }
            abort_if($old && ($old->status !== 'active' || $old->approval === 'disabled'),403);
            $id = $old->id ?? (string)Str::uuid();
            abort_unless(DB::table('sfs_nonces')->insertOrIgnore(['device_id'=>$id,'nonce'=>$ticket['nonce'],'created_at'=>now()]),409);
            $name = $old->name ?? $fields['model'];
            $values = ['webhook_public'=>null,'approval'=>'pending','enabled'=>false,'accepted'=>0,'online'=>false,
                'secret'=>Crypt::encryptString('v2:'.bin2hex($root)), 'updated_at'=>now(),
                'revision'=>($old->revision ?? 0)+1,'runtime_status'=>null,'runtime_at'=>null];
            $fingerprint = $android ?? $old->fingerprint ?? $fp;
            $values += ['installation_hash'=>$key,'fingerprint'=>$fingerprint];
            if ($old) {
                DB::table('sfs_devices')->where('id',$id)->update($values);
            } else {
                DB::table('sfs_devices')->insert($values+['id'=>$id,'status'=>'active','name'=>$name,
                    'created_at'=>now()]);
            }
            Hub::audit('device.connect',$id);
            return self::seal($root,['id'=>$id,'name'=>$name,'ADMIN_LOGO'=>Hub::systemName(),'device_code'=>strtoupper(substr($fingerprint,0,16))],$aad);
        },3);
    }

    public static function key(string $root,string $purpose): string
    {
        return hash_hkdf('sha256',$root,32,'sfs2/'.$purpose);
    }

    public static function open(string $root,array $envelope,string $aad): string
    {
        $packed = is_string($envelope['data'] ?? null) ? base64_decode($envelope['data'],true) : false;
        abort_unless($packed && strlen($packed)>28,401);
        $plain = openssl_decrypt(substr($packed,12,-16),'aes-256-gcm',self::key($root,'request'),
            OPENSSL_RAW_DATA,substr($packed,0,12),substr($packed,-16),$aad);
        abort_unless(is_string($plain),401);
        return $plain;
    }

    public static function seal(string $root,array $response,string $aad): array
    {
        $iv = random_bytes(12);
        $cipher = openssl_encrypt(json_encode($response,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE),
            'aes-256-gcm',self::key($root,'response'),OPENSSL_RAW_DATA,$iv,$tag,$aad,16);
        abort_if($cipher===false,500);
        return ['data'=>base64_encode($iv.$cipher.$tag)];
    }
}
