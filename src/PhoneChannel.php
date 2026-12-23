<?php

namespace Chencongbao\SmsForwarderService;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Only public defaults travel to every phone. Credentials and certificates stay on the device. */
final class PhoneChannel
{
    public const PRIVATE_FIELDS = [
        'token','secret','Secret','pwd','sender_keystore','sender_password','encryption_key','encryption_iv',
        'webHook','webhook','apiToken','server','webServer','sendKey','appSecret','app_secret',
        'proxyUsername','proxyPassword','username','password','url_scheme','headers','callbackUrl',
    ];

    public static function parse(array $input): array
    {
        $schemas = ChannelForms::definitions();
        $a = Validator::make($input, [
            'provider'=>['required',Rule::in(array_keys($schemas))], 'name'=>'required|string|max:48',
            'enabled'=>'required|boolean', 'defaults'=>'present|array', 'key'=>'prohibited',
            'secret'=>'prohibited','credentials'=>'prohibited','target'=>'prohibited','options'=>'prohibited',
        ])->validate();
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
            if (!$valid) throw ValidationException::withMessages(['defaults'=>'字段无效或需要在手机上设置']);
            $defaults[$k]=$value;
        }
        if (strlen(json_encode($defaults,JSON_THROW_ON_ERROR))>10000) {
            throw ValidationException::withMessages(['defaults'=>'通道配置过长']);
        }
        $name=trim($a['name']);
        if ($name==='' || preg_match('/[[:cntrl:]]/u',$name)) throw ValidationException::withMessages(['name'=>'通道名称无效']);
        return ['provider'=>$a['provider'],'name'=>$name,'enabled'=>(bool)$a['enabled'],
            'target'=>'手机确认后执行','execution'=>'phone','defaults'=>$defaults,'options'=>[]];
    }
}
