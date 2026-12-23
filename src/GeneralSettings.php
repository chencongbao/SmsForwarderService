<?php

namespace Chencongbao\SmsForwarderService;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class GeneralSettings
{
    public const DEFAULTS = [
        'sms'=>false, 'call'=>false, 'notification'=>false, 'call_types'=>[],
        'duplicate_seconds'=>0, 'start'=>'00:00', 'end'=>'00:00', 'quiet_log'=>false,
        'retries'=>0, 'timeout'=>10, 'notice'=>'', 'use_template'=>false, 'template'=>'',
    ];

    public static function parse(array $data): array
    {
        $rules = [
            'call_types'=>'present|array|max:3','call_types.*'=>'integer|distinct|in:1,2,3',
            'start'=>'required|date_format:H:i','end'=>'required|date_format:H:i',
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
        return $out;
    }

    public static function allows(array $policy, array $message): bool
    {
        $g = $policy['general'] ?? null;
        if (!$g) return true;
        if (empty($g[$message['type'] ?? ''])) return false;
        $start=$g['start'];
        $end=$g['end'];
        if ($start===$end) return true;
        if (!is_int($message['received_at'] ?? null)) return false;
        $time = (new \DateTimeImmutable('@'.$message['received_at']))->setTimezone(new \DateTimeZone($policy['zone'] ?? 'UTC'))->format('H:i');
        return $start < $end ? ($time < $start || $time >= $end) : ($time >= $end && $time < $start);
    }
}
