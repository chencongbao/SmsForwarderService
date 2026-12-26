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
        // Only allow the masked wire format. Business interpretation belongs to the host.
        $pattern = '/\ATransaction success for Rs (?!0+\.00 )[0-9]{1,12}\.[0-9]{2} from \*{4} on ' .
            '([0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}) ' .
            'Remark: \*{4}, RRN [A-Za-z0-9]{6,30} Customer Care:\*{4} KBL\z/';
        abort_unless(preg_match($pattern, $content, $parts) === 1, 422);
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $parts[1], new \DateTimeZone('UTC'));
        abort_unless($date && $date->format('Y-m-d H:i:s') === $parts[1] && !str_starts_with($parts[1], '0000-'), 422);
    }
}
