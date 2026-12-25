<?php

namespace Chencongbao\SmsForwarderService\Handlers;

use Chencongbao\SmsForwarderService\{Events\FoneBizReceiptReceived, Hub};

final class FoneBizHandler extends AbstractMessageHandler
{
    public function subscriptions(array $profile): array
    {
        $b = $profile['fonebiz'] ?? [];
        $entries = [];
        foreach (['sms','notification'] as $type) {
            if (!empty($b[$type])) {
                $entries[] = ['type'=>$type,'source'=>$b[$type],'payee'=>$b['payee'],
                    'slot'=>$type === 'sms' ? $b['slot'] : -1];
            }
        }
        return $entries;
    }

    protected function normalize(array $fields): array
    {
        $schema = ['event'=>'required|string|in:transaction_success','currency'=>'required|string|in:NPR',
            'amount'=>['required','string','regex:/\A[0-9]{1,12}\.[0-9]{2}\z/'],
            'time'=>'required|string|date_format:Y-m-d H:i:s',
            'rrn'=>['required','string','regex:/\A[A-Za-z0-9]{6,30}\z/']];
        abort_if(array_diff_key($fields,$schema),422);
        $receipt = Hub::validate($fields,$schema);
        abort_unless((float)$receipt['amount'] > 0,422);
        ksort($receipt);
        return $receipt;
    }

    protected function reference(array $fields): string
    {
        return $fields['rrn'];
    }

    protected function event(string $deviceId, array $record): object
    {
        return new FoneBizReceiptReceived($deviceId,$record);
    }
}
