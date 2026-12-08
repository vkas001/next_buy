<?php

namespace Ibiz\Modules\Masters\Services;

use Carbon\Carbon;
use Ibiz\Modules\Masters\Models\Currency;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class NrbCurrencyApiService
{
    public function fetchRates(?string $from = null, ?string $to = null, int $page = 1, int $perPage = 100): array
    {
        $fromDate = $this->normalizeDate($from ?? now()->toDateString(), 'from');
        $toDate = $this->normalizeDate($to ?? $fromDate, 'to');

        if (Carbon::parse($fromDate)->greaterThan(Carbon::parse($toDate))) {
            throw new RuntimeException('The from date must be before or equal to the to date.');
        }

        $response = Http::baseUrl($this->baseUrl())
            ->acceptJson()
            ->timeout((int) config('services.nrb.timeout', 15))
            ->retry(2, 250)
            ->get('rates', [
                'from' => $fromDate,
                'to' => $toDate,
                'page' => $page,
                'per_page' => $perPage,
            ]);

        if ($response->failed()) {
            throw new RuntimeException($this->buildErrorMessage($response->status(), $response->json()));
        }

        return $response->json();
    }

    public function fetchLatestRates(int $page = 1, int $perPage = 100): array
    {
        return $this->fetchRates(now()->toDateString(), now()->toDateString(), $page, $perPage);
    }

    public function findCurrencyRate(string $currencyCode, ?string $from = null, ?string $to = null): ?array
    {
        $payload = $this->fetchRates($from, $to);
        $currencyCode = strtoupper(trim($currencyCode));

        foreach ($payload['data']['payload'] ?? [] as $rateDate) {
            foreach ($rateDate['rates'] ?? [] as $rate) {
                if (strtoupper((string) ($rate['currency']['ISO3'] ?? '')) === $currencyCode) {
                    return [
                        'date' => $rateDate['date'] ?? null,
                        'published_on' => $rateDate['published_on'] ?? null,
                        'modified_on' => $rateDate['modified_on'] ?? null,
                        'currency' => $rate['currency'] ?? null,
                        'buy' => $rate['buy'] ?? null,
                        'sell' => $rate['sell'] ?? null,
                    ];
                }
            }
        }

        return null;
    }

    public function normalizeRatesResponse(array $response): array
    {
        $response['status'] = $response['status'] ?? ['code' => 200];
        $response['errors'] = ['validation' => $response['errors']['validation'] ?? null];
        $response['data']['payload'] = array_values(array_map([$this, 'normalizeRateDate'], $response['data']['payload'] ?? []));
        $response['pagination'] = $response['pagination'] ?? [
            'page' => 1,
            'pages' => 1,
            'total' => count($response['data']['payload'] ?? []),
            'links' => ['prev' => null, 'next' => null],
        ];

        return $response;
    }

    public function normalizeRateDate(array $rateDate): array
    {
        return [
            'date' => $rateDate['date'] ?? null,
            'published_on' => $rateDate['published_on'] ?? null,
            'rates' => array_values(array_map([$this, 'normalizeRate'], (array) ($rateDate['rates'] ?? []))),
        ];
    }

    public function normalizeRate(array $rate): array
    {
        $currency = (array) ($rate['currency'] ?? []);
        $currency['iso'] = $this->extractCurrencyIso($currency);

        return array_merge($rate, ['currency' => $currency]);
    }

    public function extractCurrencyIso(array $currency): ?string
    {
        $iso = $currency['iso'] ?? $currency['ISO3'] ?? $currency['iso3'] ?? $currency['ISO'] ?? $currency['iso_code'] ?? null;

        return $iso !== null ? strtoupper((string) $iso) : null;
    }

    public function allowedCurrencyCodes(): array
    {
        return Currency::query()
            ->pluck('code')
            ->filter()
            ->map(fn ($code) => strtoupper((string) $code))
            ->unique()
            ->values()
            ->all();
    }

    public function filterPayloadByAllowedCurrencies(array $payload, array $allowedCurrencies): array
    {
        if (empty($allowedCurrencies)) {
            return [];
        }

        $filtered = [];

        foreach ($payload as $rateDate) {
            $rates = array_values(array_filter($rateDate['rates'] ?? [], function ($rate) use ($allowedCurrencies) {
                return in_array(strtoupper((string) ($rate['currency']['iso'] ?? '')), $allowedCurrencies, true);
            }));

            if (empty($rates)) {
                continue;
            }

            $filtered[] = [
                'date' => $rateDate['date'] ?? null,
                'published_on' => $rateDate['published_on'] ?? null,
                'rates' => $rates,
            ];
        }

        return $filtered;
    }

    public function filterPayloadByCurrency(array $payload, string $currencyCode): array
    {
        $filtered = [];

        foreach ($payload as $rateDate) {
            $rates = array_values(array_filter($rateDate['rates'] ?? [], function ($rate) use ($currencyCode) {
                return strtoupper((string) ($rate['currency']['iso'] ?? '')) === $currencyCode;
            }));

            if (empty($rates)) {
                continue;
            }

            $filtered[] = [
                'date' => $rateDate['date'] ?? null,
                'published_on' => $rateDate['published_on'] ?? null,
                'rates' => $rates,
            ];
        }

        return $filtered;
    }

    public function paginatePayload(array $payload, int $page, int $perPage, ?callable $linkGenerator = null): array
    {
        $total = count($payload);
        $pages = $total === 0 ? 0 : max(1, (int) ceil($total / $perPage));
        $page = $pages === 0 ? 1 : min(max(1, $page), $pages);
        $items = $pages === 0 ? [] : array_slice($payload, ($page - 1) * $perPage, $perPage);

        $links = ['prev' => null, 'next' => null];

        if ($linkGenerator !== null) {
            $links['prev'] = $page > 1 ? $linkGenerator($page - 1) : null;
            $links['next'] = $page < $pages ? $linkGenerator($page + 1) : null;
        }

        return [
            'items' => $items,
            'meta' => [
                'page' => $page,
                'pages' => $pages,
                'total' => $total,
                'links' => $links,
            ],
        ];
    }

    protected function baseUrl(): string
    {
        return rtrim((string) config('services.nrb.base_url', 'https://www.nrb.org.np/api/forex/v1/'), '/').'/';
    }

    protected function normalizeDate(string $date, string $fieldName): string
    {
        try {
            return Carbon::parse($date)->toDateString();
        } catch (\Throwable) {
            throw new RuntimeException("The {$fieldName} date must be a valid date in Y-m-d format.");
        }
    }

    protected function buildErrorMessage(int $statusCode, mixed $payload): string
    {
        $message = 'Unable to fetch exchange rates from Nepal Rastra Bank.';

        if (is_array($payload) && ! empty($payload['message'])) {
            $message .= ' '.$payload['message'];
        }

        return $message." (HTTP {$statusCode})";
    }
}
