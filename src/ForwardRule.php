<?php

namespace Chencongbao\SmsForwarderService;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ForwardRule
{
    public const FORWARD_TYPES = ['sms' => '短信', 'notification' => '应用'];
    public const TYPES = self::FORWARD_TYPES + ['call' => '通话'];

    public const FIELDS = [
        'sms' => ['source' => '手机号 / 发件人', 'content' => '短信内容'],
        'notification' => ['source' => '应用包名', 'uid' => '应用 UID', 'title' => '通知标题', 'content' => '通知内容'],
        'call' => ['source' => '手机号', 'call_type' => '通话类型'],
    ];

    public const OPS = ['eq' => '等于', 'ne' => '不等于', 'has' => '包含', 'lacks' => '不包含', 'start' => '开头是', 'end' => '结尾是', 'regex' => '正则匹配'];

    public const CHANNELS = ['archive' => '服务端 归档', 'local' => '本机日志'];

    public const TAGS = ['{source}', '{title}', '{content}', '{time}', '{slot}', '{call_type}', '{name}'];

    public const SMS_PRESETS = ['none'=>'默认不匹配', 'kbl_success'=>'FoneBiz（仅状态）', 'kbl_receipt'=>'FoneBiz 收款回传'];
    private const KBL_PATTERN = '\ATransaction success for Rs ([0-9]{1,12}\.[0-9]{2}) from [0-9*]{7,15} on ([0-9]{4}-[0-9]{2}-[0-9]{2} [0-9:]{8}) Remark: ([0-9]{1,20}), RRN ([a-zA-Z0-9]{6,30}) Customer Care:[0-9-]{6,18} KBL\z';

    public static function parse(array $input): array
    {
        $preset = $input['preset'] ?? '';
        if (($input['type'] ?? '') === 'sms' && ($preset === 'none' || ($preset === '' && array_key_exists('preset', $input)))) {
            $preset = 'none';
            // Empty character class on both PCRE and Android. A later rule can still match.
            $input = [
                'mode'=>'and', 'conditions'=>[['field'=>'content','op'=>'regex','value'=>'[^\s\S]']],
                'use_template'=>false,'use_replace'=>false,'template'=>'','pattern'=>'','replacement'=>'',
            ] + $input;
        } elseif ($preset !== '') {
            if (($input['type'] ?? '') !== 'sms' || ! in_array($preset, ['kbl_success','kbl_receipt'], true)) {
                throw ValidationException::withMessages(['preset'=>'请选择有效的短信解析规则']);
            }
            // Use the same full-message expression for both matching and rendering on Android.
            $input = [
                'mode'=>'and', 'conditions'=>[['field'=>'content','op'=>'regex','value'=>self::KBL_PATTERN]],
                'use_template'=>true, 'template'=>'{content}', 'use_replace'=>true,
                'pattern'=>self::KBL_PATTERN,
                'replacement'=>"银行：KBL\n状态：交易成功\n金额：Rs $1\n时间：$2\n备注：$3\nRRN：$4",
            ] + $input;
        }
        $a = Validator::make($input, [
            'type' => ['required', Rule::in(array_keys(self::TYPES))],
            'name' => 'nullable|string|max:64', 'enabled' => 'required|boolean',
            'channels' => 'required|array|min:1|max:12', 'channels.*' => 'required|string|distinct|max:36',
            'logic' => 'required|in:all,success,failure',
            'slot' => 'required|integer|between:-1,1', 'mode' => 'required|in:all,and,or',
            'conditions' => 'nullable|array|max:10',
            'conditions.*.field' => 'required|string', 'conditions.*.op' => ['required', Rule::in(array_keys(self::OPS))],
            'conditions.*.value' => 'required|string|max:200',
            'use_template' => 'required|boolean', 'template' => 'nullable|string|max:1024',
            'use_replace' => 'required|boolean', 'pattern' => 'nullable|string|max:200', 'replacement' => 'nullable|string|max:200',
        ])->validate();
        $type = $a['type'];
        $error = static fn ($msg) => throw ValidationException::withMessages(['rule' => $msg]);
        if (($type === 'call' && array_values($a['channels']) !== ['local']) || (in_array('local', $a['channels'], true) && count($a['channels']) > 1)) {
            $error('当前类别不能使用这个通道');
        }
        $conditions = [];
        if ($a['mode'] !== 'all') {
            foreach ($a['conditions'] ?? [] as $c) {
                if (! isset(self::FIELDS[$type][$c['field']])) {
                    $error('请选择当前类别的匹配字段');
                }
                if ($c['op'] === 'regex') {
                    self::checkRegex($c['value']);
                }
                $conditions[] = array_intersect_key($c, array_flip(['field', 'op', 'value']));
            }
            if (! $conditions) {
                $error('请添加匹配条件');
            }
        }
        $template = $a['use_template'] ? (string) ($a['template'] ?? '') : '';
        if ($a['use_template'] && ($template === '' || preg_match('/\{[^{}]+\}/', str_replace(self::TAGS, '', $template)))) {
            $error('模板为空或含有不支持的变量');
        }
        $pattern = $a['use_replace'] ? (string) ($a['pattern'] ?? '') : '';
        if ($a['use_replace']) {
            self::checkRegex($pattern);
        }

        $binding = [];
        if ($preset === 'kbl_receipt') {
            $binding = Validator::make($input, [
                'payee'=>['required','string','regex:/\A[A-Za-z0-9_-]{1,48}\z/'],
                'receipt_device'=>'required|uuid',
                'receipt_source'=>['required','string','max:160','not_regex:/[\x00-\x1f*]/'],
            ])->validate();
            if ((int)$a['slot'] < 0 || count($a['channels']) !== 1) $error('收款回传须指定卡槽和单个手机通道');
            $binding['receipt_device'] = strtolower($binding['receipt_device']);
            $conditions[] = ['field'=>'source','op'=>'eq','value'=>$binding['receipt_source']];
        }

        return $binding + ($preset === '' ? [] : ['preset'=>$preset]) + [
            'type' => $type, 'name' => trim($a['name'] ?? '') ?: self::TYPES[$type].'规则',
            'enabled' => (bool) $a['enabled'], 'channels' => array_values($a['channels']), 'logic' => $a['logic'],
            'slot' => $type === 'notification' ? -1 : (int) $a['slot'], 'mode' => $a['mode'],
            'conditions' => $conditions, 'template' => $template, 'pattern' => $pattern,
            'replacement' => $pattern !== '' ? (string) ($a['replacement'] ?? '') : '',
            'start' => '00:00', 'end' => '00:00', 'days' => [],
        ];
    }

    private static function regex(string $pattern): string
    {
        return '~(*LIMIT_MATCH=50000)(*LIMIT_DEPTH=250)'.$pattern.'~iu';
    }

    private static function checkRegex(string $pattern): void
    {
        if (preg_match('/\\\\[1-9]|[+*?][+]|[{][0-9]{4,}[,}]/', $pattern) || $pattern === '' || str_contains($pattern, '~') || str_contains($pattern, '(?') ||
            str_contains($pattern, '(*') || @preg_match(self::regex($pattern), '') === false) {
            throw ValidationException::withMessages(['pattern' => '正则无效。请使用不带分隔符的普通表达式，不支持扩展分组或 ~']);
        }
    }

    private static function receipt(array $r, string $content): ?array
    {
        if (!preg_match('~'.self::KBL_PATTERN.'~', $content, $parts)
            || (float)$parts[1] <= 0) return null;
        $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $parts[2], new DateTimeZone('Asia/Kathmandu'));
        if (!$date || $date->format('Y-m-d H:i:s') !== $parts[2]) return null;
        return ['event'=>'transaction_success','payee'=>$r['payee'],'amount'=>$parts[1],
            'currency'=>'NPR','time'=>$parts[2],'rrn'=>$parts[4]];
    }

    public static function matches(array $r, array $m, string $zone): bool
    {
        if (! $r['enabled'] || $r['type'] !== ($m['type'] ?? null) ||
            ($r['slot'] >= 0 && $r['slot'] !== ($m['slot'] ?? -1))) {
            return false;
        }
        if (($r['preset'] ?? '') === 'kbl_receipt' && self::receipt($r, $m['content'] ?? '') === null) return false;
        if ($r['mode'] === 'all') {
            return true;
        }
        foreach ($r['conditions'] as $c) {
            $v = (string) ($m[$c['field']] ?? '');
            $s = $c['value'];
            $ok = match ($c['op']) {
                'eq' => $v === $s,'ne' => $v !== $s,'has' => str_contains($v, $s),'lacks' => ! str_contains($v, $s),
                'start' => str_starts_with($v, $s),'end' => str_ends_with($v, $s),
                'regex' => preg_match(self::regex($s), $v) === 1, default => false,
            };
            if ($r['mode'] === 'or' && $ok) {
                return true;
            }
            if ($r['mode'] === 'and' && ! $ok) {
                return false;
            }
        }

        return $r['mode'] === 'and' && ! empty($r['conditions']);
    }

    public static function render(array $r, array $m, string $zone): string
    {
        $content = (string) ($m['content'] ?? '');
        if (($r['preset'] ?? '') === 'kbl_receipt') {
            return json_encode(self::receipt($r, $content), JSON_THROW_ON_ERROR);
        }
        if ($r['pattern'] !== '') {
            $content = preg_replace(self::regex($r['pattern']), $r['replacement'], $content, 100);
            if ($content === null) {
                throw ValidationException::withMessages(['pattern' => '正则替换超出限制']);
            }
        }
        $time = (new DateTimeImmutable('@'.(int) $m['received_at']))->setTimezone(new DateTimeZone($zone));

        return mb_substr(strtr($r['template'] ?: '{content}', [
            '{name}' => $r['name'], '{source}' => $m['source'] ?? '', '{title}' => $m['title'] ?? '',
            '{content}' => $content, '{time}' => $time->format('Y-m-d H:i:s'),
            '{slot}' => ($m['slot'] ?? -1) < 0 ? '' : 'SIM-'.($m['slot'] + 1), '{call_type}' => $m['call_type'] ?? '',
        ]), 0, 8192);
    }

    public static function first(array $policy, array $message): ?array
    {
        $type = $message['type'] ?? '';
        if (!GeneralSettings::allows($policy, $message)) return null;
        if (! isset($policy['forward'][$type])) {
            return ['channels' => ['archive']];
        }
        if (! is_int($message['received_at'] ?? null) || $message['received_at'] <= 0 || $message['received_at'] > 253402300799) {
            return null;
        }
        foreach ($policy['forward'][$type] as $rule) {
            if (self::matches($rule, $message, $policy['zone'])) {
                if ($rule['template'] === '' && !empty($policy['general']['use_template'])) {
                    $rule['template'] = $policy['general']['template'];
                }
                return $rule;
            }
        }

        return null;
    }
}
