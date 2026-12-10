<?php

namespace App\Services\Automation;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

final class MakeGateway
{
    public function configured(): bool
    {
        $url = parse_url((string) config('automation.make_url'));

        return ($url['scheme'] ?? null) === 'https'
            && preg_match('/^hook(?:\.[a-z0-9-]+)?\.make\.com$/D', $url['host'] ?? '') === 1
            && ! isset($url['user']) && ! isset($url['port'])
            && strlen((string) config('automation.outbound_key')) >= 32
            && strlen((string) config('automation.inbound_key')) >= 32
            && config('automation.outbound_key') !== config('automation.inbound_key');
    }

    public function deliver(array $payload): int
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $time = (string) now()->timestamp;
        $signature = hash_hmac('sha256', "dispatch.{$time}.{$body}", config('automation.outbound_key'));

        return Http::connectTimeout(4)->timeout(8)->withoutRedirecting()
            ->withHeaders(['X-F5-Timestamp' => $time, 'X-F5-Signature' => $signature])
            ->withBody($body, 'application/json')->post(config('automation.make_url'))->status();
    }

    public function verify(Request $request, string $operation): void
    {
        $key = (string) config('automation.inbound_key');
        $time = $request->header('X-F5-Timestamp', '');
        $signature = $request->header('X-F5-Signature', '');
        abort_unless(strlen($key) >= 32 && preg_match('/^[0-9]{1,12}$/D', $time) && abs(now()->timestamp - (int) $time) <= 300
            && hash_equals(hash_hmac('sha256', "{$operation}.{$time}.".$request->getContent(), $key), $signature), 401);
    }
}
