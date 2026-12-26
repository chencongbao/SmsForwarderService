<?php

namespace Chencongbao\SmsForwarderService\Handlers;

use Chencongbao\SmsForwarderService\Events\FoneBizReceiptReceived;

final class FoneBizHandler extends AbstractMessageHandler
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

    protected function parse(string $content): array
    {
        // Only accept the fully masked KBL template produced by Android.
        $pattern = '/\ATransaction success for Rs ([0-9]{1,12}\.[0-9]{2}) from \*{4} on ' .
            '([0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}) ' .
            'Remark: \*{4}, RRN ([A-Za-z0-9]{6,30}) Customer Care:\*{4} KBL\z/';
        abort_unless(preg_match($pattern, $content, $parts) === 1, 422);
        [, $amount, $time, $rrn] = $parts;
        abort_unless(strpbrk($amount, '123456789') !== false, 422);
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $time, new \DateTimeZone('Asia/Kathmandu'));
        abort_unless($date && $date->format('Y-m-d H:i:s') === $time && !str_starts_with($time, '0000-'), 422);
        return ['amount'=>$amount, 'currency'=>'NPR', 'event'=>'transaction_success', 'rrn'=>$rrn, 'time'=>$time];
    }

    protected function event(string $deviceId, array $record): object
    {
        return new FoneBizReceiptReceived($deviceId,$record);
    }
}
