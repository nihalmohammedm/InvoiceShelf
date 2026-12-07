<?php

namespace App\Platform\WhatsApp;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * A thin client for a GOWA (go-whatsapp-web-multidevice) server: text
 * messages and files, with the server's basic auth and optional device id.
 * Configured through `services.gowa` (GOWA_URL, GOWA_USERNAME,
 * GOWA_PASSWORD, GOWA_DEVICE_ID).
 */
class GowaClient
{
    public function configured(): bool
    {
        return filled(config('services.gowa.url'));
    }

    /**
     * @throws RuntimeException when GOWA refuses or cannot be reached
     */
    public function sendText(string $phoneDigits, string $message): void
    {
        $response = $this->request()->asJson()->post('/send/message', [
            'phone' => $this->jid($phoneDigits),
            'message' => $message,
        ]);

        $this->ensureSent($response->successful(), $response->status(), $response->body());
    }

    /**
     * @throws RuntimeException when GOWA refuses or cannot be reached
     */
    public function sendFile(string $phoneDigits, string $caption, string $contents, string $filename): void
    {
        $response = $this->request()
            ->attach('file', $contents, $filename)
            ->post('/send/file', [
                'phone' => $this->jid($phoneDigits),
                'caption' => $caption,
            ]);

        $this->ensureSent($response->successful(), $response->status(), $response->body());
    }

    private function request(): PendingRequest
    {
        if (! $this->configured()) {
            throw new RuntimeException('GOWA is not configured: set GOWA_URL.');
        }

        $request = Http::baseUrl(rtrim((string) config('services.gowa.url'), '/'))
            ->timeout((int) config('services.gowa.timeout', 30))
            ->acceptJson();

        if (filled(config('services.gowa.username'))) {
            $request = $request->withBasicAuth(
                (string) config('services.gowa.username'),
                (string) config('services.gowa.password'),
            );
        }

        if (filled(config('services.gowa.device_id'))) {
            $request = $request->withHeaders(['X-Device-Id' => (string) config('services.gowa.device_id')]);
        }

        return $request;
    }

    private function jid(string $digits): string
    {
        return $digits.'@s.whatsapp.net';
    }

    private function ensureSent(bool $ok, int $status, string $body): void
    {
        if (! $ok) {
            throw new RuntimeException('GOWA refused the message (HTTP '.$status.'): '.mb_substr($body, 0, 300));
        }
    }
}
