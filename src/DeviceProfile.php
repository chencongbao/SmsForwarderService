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
                // A subscription ID is scoped to this device. A different number is also a reason to review.
                $numberChanged = !empty($slot['auto']) && !empty($card['phone']) && $slot['auto'] !== $card['phone'];
                if ($numberChanged || (isset($slot['subscription']) && $slot['subscription'] !== $sub)) {
                    $slot['changed'] = true;
                    unset($slot['manual'], $slot['note']);
                }
                $slot['subscription'] = $sub;
                $slot['auto'] = $card['phone'] ?? '';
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
            'slots' => 'required|array:0,1|size:2', 'slots.*' => 'array:manual,note,confirm',
            'slots.*.manual' => 'nullable|string|regex:/^[+]?[0-9]{4,20}$/D',
            'slots.*.note' => 'nullable|string|max:80', 'slots.*.confirm' => 'nullable|in:1',
        ]);
        abort_unless(hash_equals(self::stamp($device), $a['stamp']), 409, '设备信息已变化，请刷新后重试');
        $profile = self::read($device);
        foreach ([0, 1] as $i) {
            $slot = $profile['slots'][$i] ?? [];
            $input = $a['slots'][$i];
            abort_if(!empty($slot['changed']) && empty($input['confirm']), 422, '请确认卡槽变化');
            $slot['manual'] = $input['manual'] ?? '';
            $slot['note'] = trim($input['note'] ?? '');
            $slot['changed'] = false;
            $profile['slots'][$i] = $slot;
        }
        return ['name' => trim($a['name']), 'device_profile' => self::encode($profile)];
    }

    public static function masked(array $slot): string
    {
        $number = ($slot['manual'] ?? '') ?: ($slot['auto'] ?? '');
        return $number === '' ? '未获取号码' : (strlen($number) >= 9 ? substr($number, 0, 2) : '').'****'.substr($number, -min(4, strlen($number)-2));
    }
}
