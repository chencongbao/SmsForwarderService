<?php

namespace Chencongbao\SmsForwarderService;

final class ChannelForms
{
    public static function definitions(): array
    {
        $forms = json_decode(file_get_contents(__DIR__.'/../resources/channels.json'), true, 64, JSON_THROW_ON_ERROR);
        return $forms;
    }

    public static function icon(string $provider): string
    {
        abort_unless(isset(ForwardChannel::PROVIDERS[$provider]), 404);
        return 'data:image/webp;base64,'.base64_encode(file_get_contents(__DIR__.'/../resources/channel-icons/'.$provider.'.webp'));
    }
}
