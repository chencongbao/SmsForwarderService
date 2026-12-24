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
            abort_if(strlen($body) > ($op === 'apps' ? 1048576 : 65536), 413);
            if ($op === 'register') {
                $data = json_decode($body, true);
                abort_unless(is_array($data), 422);
                $result = Hub::register($data);
            } else {
                $result = Hub::signed($op, $body, (string) $r->header('X-Device'), (string) $r->header('X-Time'), (string) $r->header('X-Nonce'), (string) $r->header('X-Signature'));
            }

            return response()->json($result)->header('Cache-Control', 'no-store');
        } catch (HttpExceptionInterface $e) {
            return response()->json(['error' => $e->getStatusCode()], $e->getStatusCode());
        }
    }
}
