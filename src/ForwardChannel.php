<?php

namespace Chencongbao\SmsForwarderService;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ForwardChannel
{
    // Provider credentials are never returned to either the editor or the phone.
    public const LOCAL = ['sms', 'scheme'];

    public const PROVIDERS = [
        'sms' => ['短信（手机确认）', '接收号码（多个用英文逗号分隔）', ''],
        'scheme' => ['URL Scheme（手机确认）', '应用链接或 HTTPS 地址，使用 {content} 插入正文', ''],
        'socket' => ['Socket · TCP/TLS', '公网域名:端口（TLS，换行分隔 JSON）', ''],
        'webhook' => ['Webhook', 'Webhook 地址'],
        'email' => ['邮件', '收件邮箱（使用 服务端 邮件服务）', ''],
        'telegram' => ['Telegram', '聊天 ID 或 @频道', 'Bot Token'],
        'ding' => ['钉钉群机器人', '群名称', 'Access Token', '加签密钥（选填）'],
        'ding_app' => ['钉钉内部机器人', '用户 ID', 'App Key', 'App Secret'],
        'wework' => ['企业微信群机器人', '群名称', '机器人 Key'],
        'wework_app' => ['企业微信应用', '成员 ID', 'Corp ID', '应用 Secret', 'Agent ID'],
        'feishu' => ['飞书群机器人', '群名称', 'Webhook UUID', '签名密钥（选填）'],
        'feishu_app' => ['飞书应用', '接收 ID', 'App ID', 'App Secret'],
        'bark' => ['Bark', 'HTTPS 服务地址，例如 https://api.day.app', '设备 Key'],
        'gotify' => ['Gotify', 'HTTPS 服务地址', '应用 Token'],
        'serverchan' => ['Server 酱', '接收方备注', 'SendKey'],
        'pushplus' => ['PushPlus', '接收方备注', 'Token'],
    ];

    public static function parse(array $input, ?array $old): array
    {
        if (($input['execution'] ?? '') === 'phone') {
            return PhoneChannel::parse($input, $old);
        }
        if (($input['provider'] ?? '') === 'webhook') {
            throw ValidationException::withMessages(['execution'=>'Webhook 只允许手机签名发送']);
        }
        if (($old['execution'] ?? '') === 'phone') {
            throw ValidationException::withMessages(['execution'=>'手机通道不能改为服务端执行']);
        }
        $a = Validator::make($input, [
            'name' => 'required|string|max:48', 'provider' => ['required', Rule::in(array_keys(self::PROVIDERS))],
            'target' => 'required|string|max:320', 'enabled' => 'required|boolean', 'key' => 'nullable|string|max:512',
            'secret' => 'nullable|string|max:512', 'agent' => 'nullable|integer|min:1',
        ])->validate();
        $p = $a['provider'];
        $target = trim($a['target']);
        $options = ChannelOptions::parse($p, $input['options'] ?? []);
        if (preg_match('/[[:cntrl:]]/u', $a['name']) || ! trim($a['name'])) {
            throw ValidationException::withMessages(['name' => '通道名称无效']);
        }
        if ($p === 'feishu_app' && ($options['receive'] ?? '') === 'email' && ! filter_var($target, FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages(['target' => '请填写接收人的邮箱']);
        }
        $error = static fn ($msg) => throw ValidationException::withMessages(['channel' => $msg]);
        if (preg_match('/[\x00-\x1f\x7f]/', $target)) {
            $error('接收方包含无效字符');
        }
        if ($p === 'sms') {
            $numbers = array_unique(array_map('trim', explode(',', $target)));
            if (count($numbers) > 10) {
                $error('最多填写 10 个号码');
            }
            foreach ($numbers as $number) {
                if ($number !== '{sender}' && ! preg_match('/^[+]?[1-9][0-9]{5,14}$/D', $number)) {
                    $error('请填写有效的接收号码或插入发件人');
                }
            }
            $target = implode(',', $numbers);
        }
        if ($p === 'scheme' && (! preg_match('#^[A-Za-z][A-Za-z0-9+.-]*://[A-Za-z0-9.-]+(?:[/?].*)?$#D', $target)
            || in_array(strtolower(explode(':', $target)[0]), ['intent', 'content', 'file', 'javascript', 'data', 'http', 'tel', 'sms', 'smsto'], true)
            || str_contains($target, '@') || str_contains($target, '\\'))) {
            $error('只支持带主机名的应用链接或 HTTPS 地址');
        }
        if ($p === 'socket' && (! preg_match('/^([a-z0-9.-]+[.][a-z]{2,}):([0-9]{3,5})$/iD', $target, $parts)
            || ((int) $parts[2] !== 443 && ((int) $parts[2] < 1024 || (int) $parts[2] > 65535)))) {
            $error('请填写公网域名和 443 或 1024 至 65535 端口');
        }
        if ($p === 'email' && ! filter_var($target, FILTER_VALIDATE_EMAIL)) {
            $error('请填写有效邮箱');
        }
        if (in_array($p, ['bark', 'gotify'], true)) {
            $url = parse_url($target);
            if (! filter_var($target, FILTER_VALIDATE_URL) || ($url['scheme'] ?? '') !== 'https' ||
                ! empty(array_intersect_key($url, array_flip(['pass', 'user', 'query', 'fragment']))) ||
                ($url['port'] ?? 443) !== 443 || ! filter_var($url['host'], FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
                $error('请使用 HTTPS 公网域名，密钥请单独填写');
            }
        }
        $prior = $old && $old['provider'] === $p && $old['target'] === $target ? json_decode(Crypt::decryptString($old['credentials']), true) : [];
        $key = trim($a['key'] ?? '') ?: ($prior['key'] ?? '');
        $secret = trim($a['secret'] ?? '') ?: ($prior['secret'] ?? '');
        if (! in_array($p, ['email', 'sms', 'scheme', 'socket'], true) && ! $key) {
            $error('请填写通道凭据');
        }
        if (str_ends_with($p, '_app') && ! $secret) {
            $error('请填写应用密钥');
        }
        if ($p === 'wework_app' && empty($a['agent'])) {
            $error('请填写 Agent ID');
        }
        if (preg_match('/[\x00-\x1f\x7f]/', $key.$secret)) {
            $error('凭据格式错误');
        }
        if ($p === 'telegram' && ! preg_match('/^\d+:[\w-]+$/D', $key)) {
            $error('Bot Token 格式错误');
        }
        if (in_array($p, ['serverchan', 'feishu'], true) && ! preg_match('/^[A-Za-z0-9_-]+$/D', $key)) {
            $error('密钥格式错误');
        }

        return ['options' => $options, 'name' => trim($a['name']), 'target' => $target, 'provider' => $p, 'enabled' => (bool) $a['enabled'],
            'agent' => $a['agent'] ?? null, 'credentials' => Crypt::encryptString(json_encode(compact('key', 'secret'), JSON_THROW_ON_ERROR))];
    }

    public static function local(array $policy, array $rule): bool
    {
        $channels = array_column($policy['channels'] ?? [], null, 'id');
        foreach ($rule['channels'] as $id) {
            if ($id === 'local' || ($channels[$id]['execution'] ?? '') === 'phone' || in_array($channels[$id]['provider'] ?? '', self::LOCAL, true)) {
                return true;
            }
        }

        return false;
    }

    public static function summaries(array $policy): array
    {
        return array_map(static fn ($c) => array_intersect_key($c, array_flip(['id', 'name', 'provider', 'target', 'enabled', 'agent', 'options', 'execution', 'defaults', 'settings_version', 'configured'])) +
            ['label' => self::PROVIDERS[$c['provider']][0], 'details' => ChannelOptions::description($c)], $policy['channels'] ?? []);
    }
}
