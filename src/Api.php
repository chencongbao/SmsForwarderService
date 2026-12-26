<?php

namespace Chencongbao\SmsForwarderService;

use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class Api
{
    public function register(Request $request)
    {
        return $this->process($request, 'register');
    }

    public function signed(Request $request, string $operation)
    {
        return $this->process($request, $operation);
    }

    private function process(Request $r, string $op)
    {
        try {
            abort_unless($r->isSecure() && strcasecmp($r->getSchemeAndHttpHost(), Hub::url()) === 0, 403);
            abort_unless($r->isJson() && ! $r->getQueryString(), 415);
            $body = $r->getContent();
            abort_unless($r->header('X-Protocol') === '2', 426);
            $limit = $op === 'apps' ? 1048576 : 65536;
            abort_if(strlen($body) > 4*ceil(($limit+28)/3)+128, 413);
            if ($op === 'register') {
                $data = json_decode($body, true);
                abort_unless(is_array($data), 422);
                $result = DeviceTransport::register($data);
            } else {
                $result = Hub::signed($op, $body, (string) $r->header('X-Device'), (string) $r->header('X-Time'), (string) $r->header('X-Nonce'), (string) $r->header('X-Signature'));
            }

            return response()->json($result,200,[],JSON_UNESCAPED_SLASHES)->header('Cache-Control', 'no-store');
        } catch (HttpExceptionInterface $e) {
            if ($op === 'webhook' && $e->getStatusCode() >= 400 && $e->getStatusCode() < 500) {
                try {
                    event(Events\WebhookRejected::fromException($e));
                } catch (\Throwable $ignored) {
                    // Alert delivery must not change the original response.
                }
            }
            return response()->json(['error' => $e->getStatusCode()], $e->getStatusCode());
        }
    }
}
