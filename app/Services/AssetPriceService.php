<?php

namespace App\Services;

use App\Models\Asset;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AssetPriceService
{
    public function syncAll(): array
    {
        $result = ['synced' => 0, 'skipped' => 0, 'failed' => 0];

        Asset::where('status', Asset::STATUS_ACTIVE)
            ->whereNotNull('price_source')
            ->where('price_source', '!=', 'manual')
            ->each(function (Asset $asset) use (&$result) {
                $status = $this->syncAsset($asset);
                $result[$status]++;
            });

        return $result;
    }

    public function syncAsset(Asset $asset): string
    {
        try {
            if (! $this->hasApiCredentials($asset->price_source)) {
                Log::warning("Price sync skipped for {$asset->symbol}: missing {$asset->price_source} API key.");
                return 'skipped';
            }

            // Standardized return type (float|null) from fetchers
            $price = match ($asset->price_source) {
                'coingecko' => $this->fetchFromCoinGecko($asset),
                'alphavantage' => $this->fetchFromAlphaVantage($asset->symbol),
                'finnhub' => $this->fetchFromFinnhub($asset->symbol),
                default => null,
            };

            if ($price === null || $price <= 0) {
                Log::warning("Price sync skipped for {$asset->symbol}: invalid or null price returned.");
                return 'skipped';
            }

            $normalizedPrice = $this->normalizePrice((string) $price);

            $asset->update([
                'current_price' => $normalizedPrice,
            ]);

            Log::info("Price synced for {$asset->symbol}", [
                'price' => $normalizedPrice,
                'source' => $asset->price_source,
            ]);

            return 'synced';

        } catch (\Throwable $e) {
            Log::error("Price sync failed for {$asset->symbol}: " . $e->getMessage(), [
                'exception' => $e,
            ]);
            return 'failed';
        }
    }



    public function setManually(Asset $asset, string $price): void
    {
        $price = $this->normalizePrice($price);
        $asset->update(['current_price' => $price, 'price_source' => $asset->price_source ?? 'manual']);
    }

    public function recordInitialPrice(Asset $asset): void
    {
        // Prices are stored only on assets; history is generated from the current asset state.
    }

    private function normalizePrice(string $price): string
    {
        return number_format((float) $price, 8, '.', '');
    }

    private function hasApiCredentials(?string $source): bool
    {
        return match ($source) {
            'coingecko' => filled(config('services.coingecko.key')) || config('services.coingecko.require_key') !== true,
            'alphavantage' => filled(config('services.alphavantage.key')),
            'finnhub' => filled(config('services.finnhub.key')),
            default => false,
        };
    }

    private function fetchFromCoinGecko(Asset $asset): ?string
    {
        $coinId = $asset->metadata['coingecko_id'] ?? strtolower($asset->symbol);
        $response = Http::timeout(15)->retry(2, 250)->get('https://api.coingecko.com/api/v3/simple/price', [
            'ids' => $coinId,
            'vs_currencies' => 'usd',
            'x_cg_demo_api_key' => config('services.coingecko.key'),
        ]);

        if (! $response->successful()) {
            return null;
        }

        return $response->json("{$coinId}.usd");
    }

    private function fetchFromAlphaVantage(string $symbol): ?float
    {
        $response = Http::timeout(15)->get('https://alphavantage.co', [
            'function' => 'GLOBAL_QUOTE',
            'symbol' => $symbol,
            'apikey' => config('services.alphavantage.key'),
        ]);

        if (! $response->successful()) {
            Log::warning('Alpha Vantage HTTP error', [
                'symbol' => $symbol,
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
            return null;
        }

        $data = $response->json();

        // 1. Catch Alpha Vantage API error blocks
        if (isset($data['Error Message'])) {
            Log::warning('Alpha Vantage API error response', [
                'symbol' => $symbol,
                'message' => $data['Error Message'],
            ]);
            return null;
        }

        // 2. Catch Free-Tier Rate Limits
        if (isset($data['Information'])) {
            Log::warning('Alpha Vantage rate limit reached', [
                'symbol' => $symbol,
                'message' => $data['Information'],
            ]);
            return null;
        }

        // 3. Catch empty payload responses (e.g., Symbol "0386")
        if (! isset($data['Global Quote']) || empty($data['Global Quote'])) {
            Log::warning('Alpha Vantage returned empty Global Quote payload', [
                'symbol' => $symbol,
                'response' => $data,
            ]);
            return null;
        }

        // 4. FIX: Use exact key reference instead of dot-notation string
        $rawPrice = $data['Global Quote']['05. price'] ?? null;

        if ($rawPrice === null || ! is_numeric($rawPrice)) {
            Log::warning('Alpha Vantage returned no valid price key', [
                'symbol' => $symbol,
                'response' => $data,
            ]);
            return null;
        }

        return (float) $rawPrice;
    }

    private function fetchFromFinnhub(string $symbol): ?string
    {
        // Fix: Finnhub requires the API key via a 'token' parameter or an 'X-Finnhub-Token' header
        $response = Http::timeout(15)
            ->retry(2, 250)
            ->get('https://finnhub.io/api/v1/quote', [
                'symbol' => strtoupper($symbol),
                'token'  => config('services.finnhub.key'), // Pass the key directly as a parameter
            ]);

        if (! $response->successful()) {
            Log::warning("Finnhub connection drop or HTTP error for {$symbol}", [
                'status' => $response->status(),
            ]);
            return null;
        }

        $price = $response->json('c');

        // Finnhub returns c = 0 if the ticker symbol is invalid/not found
        if ($price === null || ! is_numeric($price) || (float) $price <= 0) {
            Log::warning("Finnhub returned an invalid or zero price for {$symbol}. Check if ticker exists.", [
                'response' => $response->json()
            ]);
            return null;
        }

        return (string) $price;
    }

    public function syncAssetBySymbol(string $symbol): array
    {
        $asset = Asset::where('symbol', strtoupper($symbol))->first();

        if (! $asset) {
            return [
                'success' => false,
                'message' => "Asset [{$symbol}] not found.",
            ];
        }

        if ($asset->price_source !== 'alphavantage') {
            return [
                'success' => false,
                'message' => "Asset [{$symbol}] is configured to use [{$asset->price_source}] instead of alphavantage.",
            ];
        }

        if (! $this->hasApiCredentials('alphavantage')) {
            return [
                'success' => false,
                'message' => 'Alpha Vantage API key is not configured.',
            ];
        }

        $oldPrice = $asset->current_price;

        $status = $this->syncAsset($asset);

        if ($status !== 'synced') {
            return [
                'success' => false,
                'message' => "Unable to fetch a valid Alpha Vantage price for {$asset->symbol}.",
                'status' => $status,
                'old_price' => $oldPrice,
            ];
        }

        $asset->refresh();

        return [
            'success' => true,
            'message' => "Price updated successfully for {$asset->symbol}.",
            'symbol' => $asset->symbol,
            'old_price' => $oldPrice,
            'current_price' => $asset->current_price,
            'price_source' => $asset->price_source,
            'updated_at' => $asset->updated_at,
        ];
    }
}
