<?php

namespace Chencongbao\SmsForwarderService;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Protected fields are encrypted separately and excluded from public defaults. */
final class PhoneChannel
{
    public const PRIVATE_FIELDS = [
        'token','secret','pwd','sender_keystore','sender_password','encryption_key','encryption_iv',
        'webHook','webhook','apiToken','server','webServer','sendKey','appSecret','app_secret',
        'proxyUsername','proxyPassword','username','password','url_scheme','callbackUrl',
    ];

    public static function parse(array $input, ?array $old = null): array
    {
        $schemas = ChannelForms::definitions();
        $a = Validator::make($input, [
            'provider'=>['required',Rule::in(array_keys($schemas))], 'name'=>'required|string|max:48',
            'protected_fields'=>'sometimes|array','clear_fields'=>'sometimes|array',
            'clear_fields.*'=>'string','enabled'=>'required|boolean', 'defaults'=>'present|array', 'key'=>'prohibited',
            'secret'=>'prohibited','credentials'=>'prohibited','target'=>'prohibited','options'=>'prohibited',
        ])->validate();
        if ($a['provider']==='webhook' && $old && !self::signedWebhook($old)) {
            // Require a fresh address. Never reuse old templates, URLs or secrets.
            $old = null;
        }
        $fields = [];
        foreach ($schemas[$a['provider']]['fields'] as $f) {
            if ($f['key'] !== 'heading' && !in_array($f['key'],self::PRIVATE_FIELDS,true)) {
                $fields[$f['key']] = $f;
            }
        }
        $defaults=[];
        foreach ($a['defaults'] as $k=>$value) {
            $field=$fields[$k] ?? null;
            $valid=$field && match ($field['kind'] ?? 'et') {
                'rg','sp'=>is_int($value) && array_key_exists($value,$field['choices']),
                'sb'=>is_bool($value),
                default=>is_string($value) && mb_strlen($value)<=2048 && !str_contains($value,chr(0)),
            };
            if (!$valid) throw ValidationException::withMessages(['defaults'=>'通道字段无效']);
            $defaults[$k]=$value;
        }
        if (strlen(json_encode($defaults,JSON_THROW_ON_ERROR))>10000) {
            throw ValidationException::withMessages(['defaults'=>'通道配置过长']);
        }
        $name=trim($a['name']);
        if ($name==='' || preg_match('/[[:cntrl:]]/u',$name)) throw ValidationException::withMessages(['name'=>'通道名称无效']);
        $allowed = array_intersect(self::PRIVATE_FIELDS, array_column($schemas[$a['provider']]['fields'], 'key'));
        $private = [];
        if (isset($old['sealed']) && $old['provider'] === $a['provider']) {
            $private = json_decode(Crypt::decryptString($old['sealed']),true,32,JSON_THROW_ON_ERROR);
        }
        $priorPrivate = $private;
        $fail = static fn ($error) => throw ValidationException::withMessages(['protected_fields'=>$error]);
        foreach ($a['clear_fields'] ?? [] as $key) {
            if (!in_array($key,$allowed,true)) $fail('无法清空该字段');
            unset($private[$key]);
        }
        foreach ($a['protected_fields'] ?? [] as $key=>$v) {
            if (!in_array($key,$allowed,true) || !is_string($v) || strlen($v)>8192 || str_contains($v,chr(0))) {
                $fail('加密字段无效或超长');
            }
            if (trim($v)==='') continue;
            if (in_array($key,['webServer','webHook','server','callbackUrl'],true) ||
                ($key==='webhook' && $a['provider']==='feishu')) {
                if (!filter_var($v,FILTER_VALIDATE_URL) || strtolower(parse_url($v,PHP_URL_SCHEME))!=='https') {
                    $fail('请填写完整的 HTTPS 地址');
                }
            }
            if ($key==='sender_keystore' && str_starts_with(trim($v),'/')) $fail('请填写证书内容，不能指定手机文件路径');
            $private[$key]=$v;
        }
        if (isset($private['url_scheme'])) {
            $scheme = strtolower((string)parse_url($private['url_scheme'], PHP_URL_SCHEME));
            if (!$scheme || !parse_url($private['url_scheme'], PHP_URL_HOST) ||
                in_array($scheme,['javascript','file','content','intent','tel','sms','smsto','data','http'],true)) {
                $fail('请填写带主机名的应用链接或 HTTPS 地址');
            }
        }
        if ($a['provider']==='gotify' && isset($a['protected_fields']) && empty($private['webServer'])) {
            $fail('请填写 Webhook Server 地址');
        }
        if ($a['provider']==='webhook') {
            $url = parse_url($private['webServer'] ?? '');
            if (strtolower($url['scheme'] ?? '')!=='https' || empty($url['host']) || isset($url['user']) || isset($url['pass']) || isset($url['fragment'])) {
                $fail('设备签名需要不含账号、密码和片段的 HTTPS 地址');
            }
            $defaults = ['device_signature'=>true];
            $private = ['webServer'=>$private['webServer']];
        }
        $sealed = $private ? [
            'sealed'=>Crypt::encryptString(json_encode($private, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)),
            'configured'=>array_keys($private),
        ] : [];
        // Display-only edits must not rotate the recipient identity.
        $unchanged = !empty($old['settings_version']) && $old['provider']===$a['provider']
            && ($old['defaults'] ?? [])===$defaults && $priorPrivate===$private;
        $version = $unchanged ? $old['settings_version'] : (string) \Illuminate\Support\Str::uuid();
        return ['settings_version'=>$version,'provider'=>$a['provider'],'name'=>$name,'enabled'=>(bool)$a['enabled'],
            'target'=>'手机确认后执行','execution'=>'phone','defaults'=>$defaults,'options'=>[]] + $sealed;
    }

    // Protocol marker is server-owned. It is never a user-selectable setting.
    public static function signedWebhook(array $channel): bool
    {
        return ($channel['provider'] ?? '')==='webhook' && ($channel['execution'] ?? '')==='phone'
            && ($channel['defaults'] ?? [])===['device_signature'=>true]
            && !empty($channel['settings_version']) && ($channel['configured'] ?? [])===['webServer'];
    }

    public static function forBoundPhone(array $channels, bool $signed = false): array
    {
        $out = [];
        foreach ($channels as $channel) {
            if (($channel['execution'] ?? '') !== 'phone' || !$channel['enabled'] || empty($channel['sealed'])) continue;
            if ($channel['provider']==='webhook' && (!$signed || !self::signedWebhook($channel))) continue;
            $out[$channel['id']] = json_decode(Crypt::decryptString($channel['sealed']), true, 32, JSON_THROW_ON_ERROR);
        }
        return $out;
    }
}
