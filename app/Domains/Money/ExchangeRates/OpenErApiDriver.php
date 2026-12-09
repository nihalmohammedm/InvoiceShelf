<?php

namespace App\Domains\Money\ExchangeRates;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Keyless fallback quoting daily rates for about 160 currencies, the Gulf
 * dirham among them, through open.er-api.com. FrankfurterDriver (ECB
 * reference rates) is asked first; this one covers what the ECB does not
 * publish. Like it, this driver is not registered with the module Registry.
 */
class OpenErApiDriver extends ExchangeRateDriver
{
    private string $baseUrl = 'https://open.er-api.com/v6';

    public function getExchangeRate(string $baseCurrency, string $targetCurrency): array
    {
        try {
            $response = Http::timeout(5)->get("{$this->baseUrl}/latest/{$baseCurrency}");
        } catch (ConnectionException) {
            throw new ExchangeRateException('Server not responding', 'server_error');
        }

        $rate = $response->json("rates.{$targetCurrency}");

        if (! $response->successful() || $response->json('result') !== 'success' || ! is_numeric($rate)) {
            throw new ExchangeRateException('No rate available for this currency pair', 'provider_error');
        }

        return [(float) $rate];
    }

    public function getSupportedCurrencies(): array
    {
        $response = Http::timeout(5)->get("{$this->baseUrl}/latest/USD")->json('rates');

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
