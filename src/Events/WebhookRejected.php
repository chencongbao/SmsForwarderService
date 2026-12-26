<?php

namespace Chencongbao\SmsForwarderService\Events;

use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class WebhookRejected
{
    private function __construct(public readonly int $status, public readonly string $reason) {}

    public static function fromException(HttpExceptionInterface $error): self
    {
        $status = $error->getStatusCode();
        // Never pass arbitrary exception messages, request fields or identifiers to listeners.
        $reason = match ($error->getMessage()) {
            'source_denied' => '消息来源未授权',
            'device_revision' => '设备授权或配置版本不匹配',
            'extra_fields' => '请求包含协议以外的字段',
            'received_time' => '消息接收时间格式错误或超出允许范围',
            default => match ($status) {
                401 => '请求认证失败或时间戳无效',
                403 => '访问地址、设备权限或客户端版本不符合要求',
                409 => '请求重复',
                410 => '设备不存在或已删除',
                413 => '请求体过大',
                415 => '请求格式或查询参数不符合要求',
                422 => str_starts_with($error->getMessage(), 'Invalid fields: ') ? '消息字段校验失败' : '消息结构或参数无效',
                426 => '通信协议版本不匹配',
                429 => '请求频率超限',
                default => '服务端拒绝请求',
            },
        };
        return new self($status, $reason);
    }
}
