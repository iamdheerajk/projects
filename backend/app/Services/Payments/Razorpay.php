<?php

namespace App\Services\Payments;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

final class Razorpay
{
    public function enabled(): bool
    {
        $mode = config('razorpay.mode');

        return config('razorpay.enabled') && in_array($mode, ['test', 'live'], true)
            && str_starts_with((string) config('razorpay.key_id'), "rzp_{$mode}_")
            && filled(config('razorpay.key_secret')) && filled(config('razorpay.webhook_secret'));
    }

    public function allows(string $currency): bool
    {
        return $this->enabled() && in_array($currency, config('razorpay.currencies'), true);
    }

    public function order(int $amount, string $currency, string $receipt): array
    {
        return $this->request('POST', 'orders', ['amount' => $amount, 'currency' => $currency, 'receipt' => $receipt, 'partial_payment' => false]);
    }

    public function fetchOrder(string $id): array
    {
        abort_unless(self::validId($id, 'order'), 422);

        return $this->request('GET', 'orders/'.$id);
    }

    public function findOrder(string $receipt): ?array
    {
        $matches = array_values(array_filter($this->items('orders', ['receipt' => $receipt]), fn ($item) => ($item['receipt'] ?? null) === $receipt));
        abort_if(count($matches) > 1, 503, 'Multiple Razorpay orders match this receipt.');

        return $matches[0] ?? null;
    }

    public function payment(string $id): array
    {
        abort_unless(self::validId($id, 'pay'), 422);

        return $this->request('GET', 'payments/'.$id);
    }

    public function payments(string $order): array
    {
        abort_unless(self::validId($order, 'order'), 422);

        return $this->items('orders/'.$order.'/payments');
    }

    public function refunds(string $payment): array
    {
        abort_unless(self::validId($payment, 'pay'), 422);

        return $this->items('payments/'.$payment.'/refunds');
    }

    public function refund(string $payment, int $amount, string $receipt): array
    {
        abort_unless(self::validId($payment, 'pay'), 422);

        return $this->request('POST', 'payments/'.$payment.'/refund', ['amount' => $amount, 'speed' => 'normal', 'receipt' => $receipt]);
    }

    public function verifyCallback(string $order, string $payment, string $signature): bool
    {
        return $this->enabled() && $this->signature($order.'|'.$payment, $signature, config('razorpay.key_secret'));
    }

    public function verifyWebhook(string $body, string $signature): bool
    {
        return $this->enabled() && $this->signature($body, $signature, config('razorpay.webhook_secret'));
    }

    public static function validId(string $value, string $kind): bool
    {
        return preg_match('/\A'.preg_quote($kind, '/').'_[a-zA-Z0-9]{1,64}\z/', $value) === 1;
    }

    private function signature(string $body, string $signature, string $secret): bool
    {
        return preg_match('/\A[a-f0-9]{64}\z/', $signature) && hash_equals(hash_hmac('sha256', $body, $secret), $signature);
    }

    private function items(string $path, array $filter = []): array
    {
        $items = [];
        for ($skip = 0; $skip < 1000; $skip += 100) {
            $page = $this->request('GET', $path, $filter + ['count' => 100, 'skip' => $skip])['items'] ?? null;
            abort_unless(is_array($page) && array_is_list($page), 503);
            $items = array_merge($items, $page);
            if (count($page) < 100) {
                return $items;
            }
        }
        abort(503, 'Too many payment records to reconcile automatically.');
    }

    private function request(string $method, string $path, array $data = []): array
    {
        abort_unless($this->enabled(), 503, 'Razorpay is unavailable.');
        $client = Http::acceptJson()->asJson()->withBasicAuth(config('razorpay.key_id'), config('razorpay.key_secret'))
            ->withOptions(['allow_redirects' => false])->connectTimeout(4)->timeout(8)->baseUrl('https://api.razorpay.com/v1');
        try {
            $result = $method === 'GET' ? $client->get($path, $data) : $client->post($path, $data);
        } catch (ConnectionException) {
            abort(503, 'Razorpay did not respond.');
        }
        abort_unless($result->successful() && is_array($result->json()), 503, 'Razorpay could not confirm the request.');

        return $result->json();
    }
}
