<?php

namespace Chencongbao\SmsForwarderService;

use Illuminate\Validation\ValidationException;

final class ChannelOptions
{
    // Third entry is either the explicit set of choices or the input kind.
    public static function fields(string $provider): array
    {
        $title = ['subject' => ['标题模板', '', 'text', '可用 {title}，留空使用规则名称']];
        $format = ['format' => ['消息类型', 'text', ['text' => '文本', 'markdown' => 'Markdown']]];
        $at = ['all' => ['提醒所有人', false, 'checkbox']];
        $mobile = ['mobiles' => ['提醒手机号', '', 'list', '多个号码用英文逗号分隔']];
        $card = ['format' => ['消息类型', 'text', ['text' => '文本', 'interactive' => '消息卡片']]];

        return match ($provider) {
            'sms' => [
                'sim' => ['发送卡槽提示', 'original', ['original' => '原卡', '1' => 'SIM 1', '2' => 'SIM 2'], '请在系统短信编辑器确认所选卡槽'],
                'offline' => ['仅无网络时允许打开短信编辑器', false, 'checkbox'],
            ],
            'scheme' => ['encode' => ['正文参数', 'url', ['url' => 'URL 编码', 'base64' => 'Base64 后 URL 编码']]],
            'socket' => ['packet' => ['TCP / TLS 报文', 'json', ['json' => 'JSON', 'text' => '纯文本']],
                'suffix' => ['报文结束符', 'lf', ['lf' => 'LF', 'crlf' => 'CRLF', 'none' => '无']],
                'charset' => ['发送编码', 'UTF-8', ['UTF-8' => 'UTF-8', 'GB18030' => 'GB18030']]],
            'webhook' => ['method' => ['请求方式', 'POST', ['POST' => 'POST', 'PUT' => 'PUT', 'PATCH' => 'PATCH']],
                'body' => ['参数格式', 'json', ['json' => 'JSON', 'form' => '表单']],
                'title_key' => ['标题参数名', 'title', 'identifier'], 'body_key' => ['正文参数名', 'body', 'identifier'],
                'response' => ['响应须包含', '', 'text', '留空只检查 HTTP 状态']],
            'email' => $title + ['alias' => ['发件人昵称', '', 'text'], 'format' => ['正文格式', 'text', ['text' => '纯文本', 'html' => 'HTML（正文转义）']]],
            'telegram' => ['format' => ['解析模式', 'text', ['text' => '纯文本', 'HTML' => 'HTML', 'Markdown' => 'Markdown']],
                'thread' => ['话题 ID', '', 'number'], 'silent' => ['静默通知', false, 'checkbox']],
            'ding' => $format + $title + $at + $mobile + ['users' => ['提醒钉钉 ID', '', 'list']],
            'ding_app' => $format + $title + ['robot' => ['机器人 Robot Code', '', 'identifier', '留空使用 App Key']],
            'wework' => $format + $at + $mobile + ['users' => ['提醒成员 ID', '', 'list']],
            'wework_app' => ['party' => ['部门 ID', '', 'numbers', '多个 ID 用逗号分隔'], 'tag' => ['标签 ID', '', 'numbers']] + $format,
            'feishu' => $card + $title + $at + ['users' => ['提醒 Open ID', '', 'list']],
            'feishu_app' => ['receive' => ['接收 ID 类型', 'open_id', ['open_id' => 'Open ID', 'user_id' => '用户 ID', 'union_id' => 'Union ID', 'email' => '邮箱', 'chat_id' => '群 ID']]] + $card + $title,
            'bark' => $title + ['group' => ['消息分组', '', 'text'], 'level' => ['推送级别', 'active', ['active' => '正常', 'passive' => '静默', 'timeSensitive' => '时效性']],
                'sound' => ['提示音', '', 'identifier'], 'badge' => ['角标', '', 'number'], 'icon' => ['图标地址', '', 'https'], 'url' => ['点击打开地址', '', 'https']],
            'gotify' => $title + ['priority' => ['优先级', '', 'priority', '0 至 10，留空使用应用默认值']],
            'serverchan' => $title + ['channel' => ['消息通道编号', '', 'numbers'], 'openid' => ['OpenID', '', 'list']],
            'pushplus' => $title + ['topic' => ['群组编码', '', 'identifier'], 'template' => ['消息模板', 'txt', ['txt' => '纯文本', 'markdown' => 'Markdown', 'html' => 'HTML']],
                'channel' => ['推送渠道', 'wechat', ['wechat' => '微信', 'mail' => '邮件', 'webhook' => 'Webhook']],
                'webhook' => ['Webhook 编码', '', 'identifier'], 'ttl' => ['有效期（秒）', '', 'ttl']],
        };
    }

    public static function parse(string $provider, mixed $input): array
    {
        $fields = self::fields($provider);
        $fail = static fn ($msg) => throw ValidationException::withMessages(['options' => $msg]);
        if (! is_array($input) || array_diff_key($input, $fields)) {
            $fail('配置项与通道类型不符');
        }
        $out = [];
        foreach ($fields as $key => [$label, $default, $kind]) {
            $value = $input[$key] ?? $default;
            if ($kind === 'checkbox') {
                if (! is_bool($value)) {
                    $fail($label.'必须为开关');
                }
                if ($value) {
                    $out[$key] = true;
                }

                continue;
            }
            if (! is_string($value) && ! is_int($value)) {
                $fail($label.'格式错误');
            }
            $value = trim((string) $value);
            if ($value === '' && $default === '') {
                continue;
            }
            if ($value === '' || mb_strlen($value) > 320 || preg_match('/[[:cntrl:]]/u', $value)) {
                $fail($label.'无效或过长');
            }
            $ok = is_array($kind) ? array_key_exists($value, $kind) : match ($kind) {
                'identifier' => preg_match('/^[a-zA-Z0-9_.-]{1,80}$/D', $value),
                'number' => preg_match('/^[0-9]{1,10}$/D', $value) && ($key !== 'thread' || (int) $value > 0),
                'priority' => preg_match('/^(10|[0-9])$/D', $value),
                'ttl' => ctype_digit($value) && (int) $value > 0 && (int) $value <= 86400,
                'numbers' => preg_match('/^[0-9]+(,[0-9]+)*$/D', $value),
                'list' => preg_match('/^[a-zA-Z0-9+_.@-]+(,[a-zA-Z0-9+_.@-]+)*$/D', $value),
                'https' => filter_var($value, FILTER_VALIDATE_URL) && str_starts_with($value, 'https://') && ! array_intersect_key(parse_url($value), array_flip(['user', 'pass', 'query', 'fragment'])),
                'text' => true,
            };
            if (! $ok) {
                $fail($label.'格式错误');
            }
            if ($value !== $default) {
                $out[$key] = $value;
            }
        }
        if ($provider === 'webhook' && ($out['title_key'] ?? 'title') === ($out['body_key'] ?? 'body')) {
            $fail('标题与正文参数名不能相同');
        }
        if ($provider === 'pushplus' && (($out['channel'] ?? 'wechat') === 'webhook') !== isset($out['webhook'])) {
            $fail('仅 Webhook 渠道需要填写 Webhook 编码');
        }
        if ($provider === 'wework' && isset($out['format']) && array_intersect_key($out, array_flip(['all', 'users', 'mobiles']))) {
            $fail('企业微信 Markdown 不支持提醒，请使用文本');
        }

        return $out;
    }

    public static function description(array $channel): string
    {
        if (($channel['execution'] ?? '') === 'phone') return '需要在手机上配置、测试并确认';
        $items = [];
        foreach (self::fields($channel['provider']) as $k => [$label,$default,$kind]) {
            $v = $channel['options'][$k] ?? $default;
            if ($v === '' || $v === false) {
                continue;
            }
            $items[] = $label.' '.(is_array($kind) ? $kind[$v] : ($v === true ? '是' : $v));
        }

        return implode(' · ', $items);
    }
}
