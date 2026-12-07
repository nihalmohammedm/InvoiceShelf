<?php

namespace App\Domains\Money\ExchangeRates;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Keyless fallback quoting European Central Bank reference rates through
 * Frankfurter. It is not registered with the module Registry: it never shows in
 * the provider list, and ExchangeRateLookup asks it only when no configured
 * provider answers.
 */
class FrankfurterDriver extends ExchangeRateDriver
{
    private string $baseUrl = 'https://api.frankfurter.dev/v1';

    public function getExchangeRate(string $baseCurrency, string $targetCurrency): array
    {
        try {
            $response = Http::timeout(5)
                ->get("{$this->baseUrl}/latest", ['base' => $baseCurrency, 'symbols' => $targetCurrency]);
        } catch (ConnectionException) {
            throw new ExchangeRateException('Server not responding', 'server_error');
        }

        $rate = $response->json("rates.{$targetCurrency}");

        if (! $response->successful() || ! is_numeric($rate)) {
            throw new ExchangeRateException('No rate available for this currency pair', 'provider_error');
        }

        return [(float) $rate];
    }

    public function getSupportedCurrencies(): array
    {
        $response = Http::timeout(5)->get("{$this->baseUrl}/currencies")->json();

        if (! is_array($response)) {
            throw new ExchangeRateException('Server not responding', 'server_error');
        }

        return array_keys($response);
    }

    public function validateConnection(): array
    {
        return $this->getExchangeRate('USD', 'EUR');
    }
}
