<?php

namespace Chencongbao\SmsForwarderService;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class GeneralSettings
{
    public const DEFAULTS = [
        'sms'=>false, 'call'=>false, 'notification'=>false, 'call_types'=>[],
        'duplicate_seconds'=>0,
        'retries'=>3, 'timeout'=>10, 'notice'=>'', 'use_template'=>false, 'template'=>'',
    ];

    public static function parse(array $data): array
    {
        $rules = [
            'call_types'=>'present|array|max:3','call_types.*'=>'integer|distinct|in:1,2,3',
            'duplicate_seconds'=>'required|integer|between:0,120',
            'retries'=>'required|integer|between:0,10','timeout'=>'required|integer|between:1,60',
            'notice'=>'nullable|string|max:160','template'=>'nullable|string|max:1024',
        ];
        foreach (self::DEFAULTS as $key=>$value) {
            if (is_bool($value)) {
                $rules[$key] = 'required|boolean';
            }
        }
        $values = Validator::make($data, $rules)->validate();
        $out = [];
        foreach (self::DEFAULTS as $key=>$default) {
            $value = $values[$key] ?? $default;
            $out[$key] = match (gettype($default)) {
                'boolean'=>(bool)$value, 'integer'=>(int)$value,
                'array'=>array_values(array_map('intval',$value)), default=>trim($value),
            };
        }
        if ($out['call'] && !$out['call_types']) {
            throw ValidationException::withMessages(['call_types'=>'请选择通话类型']);
        }
        if ($out['use_template'] && ($out['template']==='' || preg_match('/\\{[^{}]+\\}/',str_replace(ForwardRule::TAGS,'',$out['template'])))) {
            throw ValidationException::withMessages(['template'=>'请填写模板并使用支持的标签']);
        }
        foreach (['sms','notification'] as $type) {
            $key = $type.'_sources';
            $list = $data[$key] ?? [];
            if (!is_array($list) || !array_is_list($list) || count($list)>50) {
                throw ValidationException::withMessages([$key=>'每类最多选择 50 个来源']);
            }
            foreach ($list as $source) {
                if (!is_string($source) || !self::validSource($type,$source)) {
                    throw ValidationException::withMessages([$key=>$type==='sms' ? '短信来源只允许填写数字号码' : '请选择有效的应用包名']);
                }
            }
            $out[$key] = array_values(array_unique($list));
        }
        return $out;
    }

    public static function validSource(string $type, string $source): bool
    {
        return $type === 'sms' ? (bool)preg_match('/\A[0-9]{1,20}\z/', $source)
            : ($type === 'notification' && strlen($source)<=160 && (bool)preg_match('/\A[A-Za-z]\w*(?:\.[A-Za-z]\w*)+\z/', $source));

    }

    public static function allows(array $policy, array $message): bool
    {
        $g = $policy['general'] ?? null;
        return !$g || !empty($g[$message['type'] ?? '']);
    }
}
