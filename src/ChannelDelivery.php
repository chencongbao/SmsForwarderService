<?php

namespace Chencongbao\SmsForwarderService;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

class ChannelDelivery
{
    public function deliver(string $device, array $policy, array $rule, array $message): bool
    {
        $channels = array_column($policy['channels'] ?? [], null, 'id');
        $body = ForwardRule::render($rule, $message, $policy['zone']);
        $results = [];
        foreach ($rule['channels'] as $id) {
            if (! DB::table('sfs_devices')->where('id', $device)->where('status', 'active')->where('approval', 'approved')->where('enabled', true)
                ->where('revision', $message['revision'])->whereColumn('accepted', 'revision')->exists()) {
                return false;
            }
            $channel = $channels[$id] ?? null;
            $ok = $id === 'archive';
            if ($channel && $channel['enabled'] && ($channel['execution'] ?? '') !== 'phone') {
                try {
                    $this->send($channel, $rule['name'], $body);
                    $ok = true;
                } catch (\Throwable $e) {
                    // Never include credentials, URLs or private messages in the audit log.
                    $ok = false;
                }
            }
            Hub::audit('forward.'.($ok ? 'ok' : 'failed').'.'.$id, $device, 'system');
            $results[] = $ok;
            if ($ok && $rule['logic'] === 'success') {
                break;
            }
            if (! $ok && $rule['logic'] === 'failure') {
                break;
            }
        }

        return $rule['logic'] === 'success' ? in_array(true, $results, true) : $results && ! in_array(false, $results, true);
    }

    protected function send(array $c, string $title, string $body): void
    {
        ['key' => $key,'secret' => $secret] = json_decode(Crypt::decryptString($c['credentials']), true, 512, JSON_THROW_ON_ERROR);
        $to = $c['target'];
        $p = $c['provider'];
        $options = $c['options'] ?? [];
        if (isset($options['subject'])) {
            $title = str_replace('{title}', $title, $options['subject']);
        }
        $text = $title."\n".$body;
        $headers = [];
        switch ($p) {
            case 'socket':
                [$host,$port] = explode(':', $to);
                $ip = $this->publicAddress($host);
                $ctx = stream_context_create(['ssl' => ['peer_name' => $host, 'verify_peer' => true, 'verify_peer_name' => true]]);
                $stream = stream_socket_client("tls://{$ip}:{$port}", $errno, $why, 4, STREAM_CLIENT_CONNECT, $ctx);
                if (! $stream) {
                    throw new RuntimeException;
                }
                try {
                    stream_set_timeout($stream, 4);
                    $packet = ChannelPayload::packet($options, $title, $body);
                    if (fwrite($stream, $packet) !== strlen($packet)) {
                        throw new RuntimeException;
                    }
                } finally {
                    fclose($stream);
                }

                return;
            case 'email':
                if (! in_array(config('mail.default'), ['smtp', 'ses', 'postmark', 'mailgun'], true)) {
                    throw new RuntimeException;
                }
                $configure = static function ($message) use ($to, $title, $options) {
                    $message->to($to)->subject($title);
                    if (isset($options['alias'])) {
                        $message->from(config('mail.from.address'), $options['alias']);
                    }
                };
                $sent = ($options['format'] ?? '') === 'html'
                    ? Mail::html(nl2br(e($body)), $configure)
                    : Mail::raw($body, $configure);
                if (! $sent) {
                    throw new RuntimeException;
                }

                return;
            case 'webhook':
                $url = $to;
                if ($key !== '') {
                    $headers[] = 'Authorization: Bearer '.$key;
                }
                $payload = compact('title', 'body');
                break;
            case 'telegram':
                $url = "https://api.telegram.org/bot{$key}/sendMessage";
                $payload = ['chat_id' => $to, 'text' => $text, 'disable_web_page_preview' => true];
                break;
            case 'bark':
                $url = rtrim($to, '/').'/push';
                $payload = ['device_key' => $key, 'title' => $title, 'body' => $body];
                break;
            case 'gotify':
                $url = rtrim($to, '/').'/message';
                $headers[] = 'X-Gotify-Key: '.$key;
                $payload = ['title' => $title, 'message' => $body];
                break;
            case 'pushplus':
                $url = 'https://www.pushplus.plus/send';
                $payload = ['token' => $key, 'title' => $title, 'content' => $body, 'template' => 'txt'];
                break;
            case 'serverchan':
                $url = "https://sctapi.ftqq.com/{$key}.send";
                $payload = ['title' => $title, 'desp' => $body];
                break;
            case 'ding':
                $url = 'https://oapi.dingtalk.com/robot/send?access_token='.rawurlencode($key);
                if ($secret !== '') {
                    $ts = (string) (int) (microtime(true) * 1000);
                    $sig = base64_encode(hash_hmac('sha256', $ts."\n".$secret, $secret, true));
                    $url .= '&timestamp='.$ts.'&sign='.rawurlencode($sig);
                }
                $payload = ['msgtype' => 'text', 'text' => ['content' => $text]];
                break;
            case 'ding_app':
                $auth = $this->request('https://api.dingtalk.com/v1.0/oauth2/accessToken', ['appKey' => $key, 'appSecret' => $secret]);
                if (empty($auth['accessToken'])) {
                    throw new RuntimeException;
                }
                $headers[] = 'x-acs-dingtalk-access-token: '.$auth['accessToken'];
                $url = 'https://api.dingtalk.com/v1.0/robot/oToMessages/batchSend';
                $payload = ['robotCode' => $key, 'userIds' => [$to], 'msgKey' => 'sampleText', 'msgParam' => json_encode(['content' => $text])];
                break;
            case 'wework':
                $url = 'https://qyapi.weixin.qq.com/cgi-bin/webhook/send?key='.rawurlencode($key);
                $payload = ['msgtype' => 'text', 'text' => ['content' => $text]];
                break;
            case 'wework_app':
                $auth = $this->request('https://qyapi.weixin.qq.com/cgi-bin/gettoken?'.http_build_query(['corpid' => $key, 'corpsecret' => $secret]), null);
                if (empty($auth['access_token'])) {
                    throw new RuntimeException;
                }
                $url = 'https://qyapi.weixin.qq.com/cgi-bin/message/send?access_token='.rawurlencode($auth['access_token']);
                $payload = ['touser' => $to, 'agentid' => (int) $c['agent'], 'msgtype' => 'text', 'text' => ['content' => $text]];
                break;
            case 'feishu':
                $url = 'https://open.feishu.cn/open-apis/bot/v2/hook/'.$key;
                $payload = ['msg_type' => 'text', 'content' => ['text' => $text]];
                if ($secret !== '') {
                    $ts = (string) time();
                    $payload += ['timestamp' => $ts, 'sign' => base64_encode(hash_hmac('sha256', '', $ts."\n".$secret, true))];
                }
                break;
            case 'feishu_app':
                $auth = $this->request('https://open.feishu.cn/open-apis/auth/v3/tenant_access_token/internal', ['app_id' => $key, 'app_secret' => $secret]);
                if (empty($auth['tenant_access_token'])) {
                    throw new RuntimeException;
                }
                $url = 'https://open.feishu.cn/open-apis/im/v1/messages?receive_id_type='.($options['receive'] ?? 'open_id');
                $headers[] = 'Authorization: Bearer '.$auth['tenant_access_token'];
                $payload = ['receive_id' => $to, 'msg_type' => 'text', 'content' => json_encode(['text' => $text])];
                break;
            default: throw new RuntimeException;
        }
        $payload = ChannelPayload::format($p, $options, $payload, $title, $text);
        $result = $this->request($url, $payload, $headers, $p === 'serverchan' || ($options['body'] ?? '') === 'form',
            $options['method'] ?? 'POST', $options['response'] ?? '');
        $success = match ($p) {
            'telegram' => ($result['ok'] ?? false) === true,
            'ding','wework','wework_app' => ($result['errcode'] ?? -1) === 0,
            'feishu','feishu_app','serverchan' => ($result['code'] ?? -1) === 0,
            'pushplus','bark' => ($result['code'] ?? -1) === 200,
            'gotify' => isset($result['id']),
            'ding_app' => ! empty($result['processQueryKey']),
            'webhook' => true,default => false,
        };
        if (! $success) {
            throw new RuntimeException;
        }
    }

    // Only HTTPS on public DNS names. Pin the checked address and never follow redirects.
    protected function request(string $url, ?array $data, array $headers = [], bool $form = false, string $method = 'POST', string $expected = ''): array
    {
        $host = parse_url($url, PHP_URL_HOST);
        if (! $host || ! preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/iD', $host) || str_contains($url, '\\')) {
            throw new RuntimeException;
        }
        $ip = $this->publicAddress($host);
        $ch = curl_init($url);
        $response = '';
        $headers[] = 'Content-Type: '.($form ? 'application/x-www-form-urlencoded' : 'application/json');
        curl_setopt_array($ch, [CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_PROXY => '', CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_RESOLVE => ["$host:443:$ip"], CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 6, CURLOPT_HTTPHEADER => $headers,
            CURLOPT_WRITEFUNCTION => static function ($ch, $chunk) use (&$response) {
                if (strlen($response) + strlen($chunk) > 65536) {
                    return 0;
                }
                $response .= $chunk;

                return strlen($chunk);
            }]);
        if ($data !== null) {
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $form ? http_build_query($data) : json_encode($data, JSON_THROW_ON_ERROR));
        }
        if (! curl_exec($ch) || intdiv(curl_getinfo($ch, CURLINFO_HTTP_CODE), 100) !== 2) {
            throw new RuntimeException;
        }
        if ($expected !== '' && ! str_contains($response, $expected)) {
            throw new RuntimeException;
        }
        $json = json_decode($response, true);

        return is_array($json) ? $json : [];
    }

    private function publicAddress(string $host): string
    {
        $ip = gethostbyname($host);
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) ||
            (ip2long($ip) >> 22) === (ip2long('100.64.0.0') >> 22) || (int) explode('.', $ip)[0] >= 224) {
            throw new RuntimeException;
        }

        return $ip;
    }
}
