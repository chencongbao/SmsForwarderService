<?php

namespace Chencongbao\SmsForwarderService;

final class ChannelPayload
{
    public static function packet(array $options, string $title, string $body): string
    {
        $data = ($options['packet'] ?? 'json') === 'text' ? $body : json_encode(compact('title', 'body'), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $data .= match ($options['suffix'] ?? 'lf') {
            'none' => '','crlf' => "\r\n",default => "\n"
        };

        return mb_convert_encoding($data, $options['charset'] ?? 'UTF-8', 'UTF-8');
    }

    public static function format(string $provider, array $o, array $data, string $title, string $text): array
    {
        $markdown = ($o['format'] ?? 'text') === 'markdown';
        $all = $o['all'] ?? false;
        $users = isset($o['users']) ? explode(',', $o['users']) : [];
        $mobiles = isset($o['mobiles']) ? explode(',', $o['mobiles']) : [];
        switch ($provider) {
            case 'webhook':
                return [($o['title_key'] ?? 'title') => $data['title'], ($o['body_key'] ?? 'body') => $data['body']];
            case 'telegram':
                if (isset($o['thread'])) {
                    $data['message_thread_id'] = (int) $o['thread'];
                }
                if (isset($o['format'])) {
                    $data['parse_mode'] = $o['format'];
                }
                if (isset($o['silent'])) {
                    $data['disable_notification'] = true;
                }
                break;
            case 'bark':
                $data += array_intersect_key($o, array_flip(['group', 'level', 'sound', 'icon', 'url']));
                if (isset($o['badge'])) {
                    $data['badge'] = (int) $o['badge'];
                }
                break;
            case 'gotify':
                if (isset($o['priority'])) {
                    $data['priority'] = (int) $o['priority'];
                }
                break;
            case 'pushplus':
                $data = array_replace($data, array_intersect_key($o, array_flip(['topic', 'template', 'channel', 'webhook'])));
                if (isset($o['ttl'])) {
                    $data['timestamp'] = (int) (microtime(true) * 1000) + 1000 * (int) $o['ttl'];
                }
                break;
            case 'serverchan':
                if (isset($o['channel'])) {
                    $data['channel'] = str_replace(',', '|', $o['channel']);
                }
                if (isset($o['openid'])) {
                    $data['openid'] = $o['openid'];
                }
                break;
            case 'ding':
                if ($markdown) {
                    $data = ['msgtype' => 'markdown', 'markdown' => compact('title', 'text')];
                }
                if ($all || $users || $mobiles) {
                    $data['at'] = ['isAtAll' => $all, 'atMobiles' => $mobiles, 'atUserIds' => $users];
                }
                break;
            case 'ding_app':
                if (isset($o['robot'])) {
                    $data['robotCode'] = $o['robot'];
                }
                if ($markdown) {
                    $data['msgKey'] = 'sampleMarkdown';
                    $data['msgParam'] = json_encode(compact('title', 'text'), JSON_THROW_ON_ERROR);
                }
                break;
            case 'wework':
                if ($markdown) {
                    return ['msgtype' => 'markdown', 'markdown' => ['content' => $text]];
                }
                if ($all || $users) {
                    $data['text']['mentioned_list'] = $all ? ['@all'] : $users;
                }
                if ($mobiles) {
                    $data['text']['mentioned_mobile_list'] = $mobiles;
                }
                break;
            case 'wework_app':
                foreach (['party', 'tag'] as $key) {
                    if (isset($o[$key])) {
                        $data['to'.$key] = str_replace(',', '|', $o[$key]);
                    }
                }
                if ($markdown) {
                    $data['msgtype'] = 'markdown';
                    $data['markdown'] = $data['text'];
                    unset($data['text']);
                }
                break;
            case 'feishu':
            case 'feishu_app':
                $card = ($o['format'] ?? 'text') === 'interactive';
                foreach ($all ? ['all'] : $users as $user) {
                    $text .= $card ? ' <at id='.$user.'></at>' : ' <at user_id="'.$user.'"></at>';
                }
                $data['msg_type'] = $card ? 'interactive' : 'text';
                $content = $card ? ['header' => ['title' => ['tag' => 'plain_text', 'content' => $title]], 'elements' => [['tag' => 'markdown', 'content' => $text]]] : ['text' => $text];
                if ($provider === 'feishu_app') {
                    $data['content'] = json_encode($content, JSON_THROW_ON_ERROR);
                } else {
                    unset($data['content']);
                    $data[$card ? 'card' : 'content'] = $content;
                }
                break;
        }

        return $data;
    }
}
