<?php

namespace Chencongbao\SmsForwarderService;

final class ChannelForms
{
    public static function definitions(): array
    {
        $forms = json_decode(file_get_contents(__DIR__.'/../resources/channels.json'), true, 64, JSON_THROW_ON_ERROR);
        array_unshift($forms['webhook']['fields'], [
            'key'=>'device_signature','kind'=>'sb','label'=>'设备签名（ECDSA P-256）',
            'tip'=>'仅用于已对接验签的业务系统。启用后使用固定 HTTPS POST JSON 格式，停用模板、代理和自定义请求头。需新版手机端。',
            'default'=>false,
        ]);
        return $forms;
    }

    public static function icon(string $provider): string
    {
        abort_unless(isset(ForwardChannel::PROVIDERS[$provider]), 404);
        return 'data:image/webp;base64,'.base64_encode(file_get_contents(__DIR__.'/../resources/channel-icons/'.$provider.'.webp'));
    }
}
