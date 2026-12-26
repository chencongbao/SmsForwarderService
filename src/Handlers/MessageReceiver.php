<?php

namespace Chencongbao\SmsForwarderService\Handlers;

final class MessageReceiver extends AbstractMessageHandler
{
    public function subscriptions(array $general): array
    {
        $entries = [];
        foreach (['sms','notification'] as $type) {
            foreach ($general[$type.'_sources'] ?? [] as $source) {
                if (is_string($source)) {
                    $entries[] = ['type'=>$type,'source'=>$source];
                }
            }
        }
        return $entries;
    }

    protected function validateContent(string $content): void
    {

    }
}
