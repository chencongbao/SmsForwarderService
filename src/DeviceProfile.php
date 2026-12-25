<?php

namespace Chencongbao\SmsForwarderService;

use Illuminate\Support\Facades\Crypt;

final class DeviceProfile
{
    public static function read(object $device): array
    {
        return empty($device->device_profile) ? [] :
            json_decode(Crypt::decryptString($device->device_profile), true, 16, JSON_THROW_ON_ERROR);
    }

    private static function encode(array $profile): string
    {
        return Crypt::encryptString(json_encode($profile, JSON_THROW_ON_ERROR));
    }

    public static function sync(object $device, array $data): array
    {
        $a = Hub::validate($data, [
            'model' => 'nullable|string|max:64',
            'cards' => 'sometimes|array|max:4',
            'cards.*' => 'array:slot,subscription,phone',
            'cards.*.slot' => 'required|integer|distinct|between:0,3',
            'cards.*.subscription' => 'required|integer|min:0',
            'cards.*.phone' => 'nullable|string|regex:/^[+]?[0-9]{4,20}$/D',
        ]);
        $profile = self::read($device);
        $before = $profile;
        $profile['model'] = $a['model'] ?? $profile['model'] ?? '';
        if (isset($a['cards'])) {
            $cards = array_column($a['cards'], null, 'slot');
            foreach ([0, 1] as $i) {
                $slot = $profile['slots'][$i] ?? [];
                $card = $cards[$i] ?? [];
                $sub = isset($card['subscription']) ? (int) $card['subscription'] : null;
                $slot['subscription'] = $sub;
                unset($slot['changed']); // Legacy subscription-change flag.
                $current = self::number($slot);
                $incoming = $card['phone'] ?? '';
                if ($incoming === '') {
                    // Never offer a stale candidate when the card is absent or unreadable.
                    unset($slot['pending']);
                } elseif ($current === '' || $incoming === $current) {
                    $slot['auto'] = $incoming;
                    unset($slot['pending'], $slot['ignored']);
                } elseif ($incoming !== ($slot['ignored'] ?? null)) {
                    $slot['pending'] = $incoming;
                    unset($slot['ignored']);
                }
                $profile['slots'][$i] = $slot;
            }
        }
        return $profile === $before ? [] : ['device_profile' => self::encode($profile)];
    }

    public static function stamp(object $device): string
    {
        return hash('sha256', json_encode([$device->name, $device->device_profile]));
    }

    public static function edit(object $device, array $data): array
    {
        $a = Hub::validate($data, [
            'name' => 'required|string|max:80', 'stamp' => 'required|string',
            'slots' => 'required|array:0,1|size:2', 'slots.*' => 'array:manual,note,decision',
            'slots.*.manual' => 'nullable|string|regex:/^[+]?[0-9]{4,20}$/D',
            'slots.*.note' => 'nullable|string|max:80', 'slots.*.decision' => 'nullable|string|in:keep,replace',
        ]);
        abort_unless(hash_equals(self::stamp($device), $a['stamp']), 409, '设备信息已变化，请刷新后重试');
        $profile = self::read($device);
        foreach ([0, 1] as $i) {
            $slot = $profile['slots'][$i] ?? [];
            $input = $a['slots'][$i];
            $decision = $input['decision'] ?? null;
            if (!empty($slot['pending'])) {
                abort_unless(in_array($decision, ['keep', 'replace'], true), 422, '请选择保留原号码或使用新号码');
                if ($decision === 'replace') {
                    $slot['auto'] = $slot['pending'];
                    unset($slot['manual'], $slot['ignored']);
                } else {
                    $slot['ignored'] = $slot['pending'];
                }
                unset($slot['pending']);
            } else {
                abort_if($decision !== null, 409, '待确认号码已变化');
                if (array_key_exists('manual', $input)) {
                    $slot['manual'] = $input['manual'] ?? '';
                    if (self::number($slot) !== self::number($profile['slots'][$i] ?? [])) {
                        unset($slot['ignored']);
                    }
                }
                if (array_key_exists('note', $input)) {
                    $slot['note'] = trim($input['note'] ?? '');
                }
            }
            unset($slot['changed']);
            $profile['slots'][$i] = $slot;
        }
        $changes = [];
        if (array_key_exists('fonebiz',$data)) {
            $binding = Hub::validate($data, [
                'fonebiz'=>'required|array:payee,sms,notification,slot',
                'fonebiz.payee'=>['nullable','string','regex:/\A[A-Za-z0-9_-]{1,48}\z/'],
                'fonebiz.sms'=>['nullable','string','regex:/\A[+A-Za-z0-9_. -]{1,64}\z/'],
                'fonebiz.notification'=>['nullable','string','max:160','regex:/\A[a-zA-Z][\w]*(?:\.[a-zA-Z][\w]*)+\z/'],
                'fonebiz.slot'=>'nullable|integer|in:0,1',
            ])['fonebiz'];
            $binding = array_map(static fn ($v)=>trim((string)$v), $binding);
            $old = $profile['fonebiz'] ?? null;
            if (empty($binding['sms']) && empty($binding['notification'])) {
                abort_unless(empty($binding['payee']),422,'请填写短信来源或应用包名');
                unset($profile['fonebiz']);
            } else {
                abort_if(empty($binding['payee']) || (!empty($binding['sms']) && !in_array($binding['slot'] ?? '', ['0','1'],true)),422,'请确认收款人编号和短信卡槽');
                $binding['slot'] = empty($binding['sms']) ? -1 : (int)$binding['slot'];
                $profile['fonebiz'] = $binding;
            }
            if ($old != ($profile['fonebiz'] ?? null)) {
                $changes = ['revision'=>$device->revision+1,'accepted'=>0];
            }
        }
        return $changes + ['name' => trim($a['name']), 'device_profile' => self::encode($profile)];
    }

    public static function number(array $slot): string
    {
        return ($slot['manual'] ?? '') ?: ($slot['auto'] ?? '');
    }

    public static function masked(array $slot): string
    {
        $number = self::number($slot);
        return $number === '' ? '未获取号码' : (strlen($number) >= 9 ? substr($number, 0, 2) : '').'****'.substr($number, -min(4, strlen($number)-2));
    }
}
