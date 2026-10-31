<?php

namespace App\Services;

use App\Repositories\CurrencyRepository;
use Symfony\Component\HttpKernel\Exception\HttpException;

class CurrencyService
{
    public function __construct(
        private readonly CurrencyRepository $currencyRepository
    ) {}

    /**
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function list(
        int $page,
        int $perPage,
        string $search = '',
        string $sort = '',
        string $order = 'asc',
        array $filters = []
    ): array {
        return $this->currencyRepository->list(
            page: $page,
            perPage: $perPage,
            filters: $filters,
            search: $search !== '' ? $search : null,
            sort: $sort !== '' ? $sort : null,
            order: $order,
        );
    }

    public function find(int $id): array
    {
        $row = $this->currencyRepository->findById($id);
        if ($row === null) {
            throw new HttpException(404, __('api.currency.not_found'));
        }

        return $row;
    }

    public function create(array $payload): array
    {
        $code = strtoupper(trim((string) ($payload['code'] ?? '')));
        if ($this->currencyRepository->codeExists($code)) {
            throw new HttpException(422, __('api.currency.code_exists'));
        }

        return $this->currencyRepository->create($payload);
    }

    public function update(int $id, array $payload): array
    {
        $existing = $this->currencyRepository->findById($id);
        if ($existing === null) {
            throw new HttpException(404, __('api.currency.not_found'));
        }

        $currentCode = strtoupper((string) ($existing['code'] ?? ''));
        if ($currentCode === 'VND' && array_key_exists('code', $payload)) {
            $nextCode = strtoupper(trim((string) $payload['code']));
            if ($nextCode !== 'VND') {
                throw new HttpException(422, __('api.currency.cannot_rename_vnd'));
            }
        }

        if (array_key_exists('code', $payload)) {
            $code = strtoupper(trim((string) $payload['code']));
            if ($this->currencyRepository->codeExists($code, $id)) {
                throw new HttpException(422, __('api.currency.code_exists'));
            }
        }

        return $this->currencyRepository->update($id, $payload);
    }

    public function delete(int $id): void
    {
        $code = $this->currencyRepository->findCodeById($id);
        if ($code === null) {
            throw new HttpException(404, __('api.currency.not_found'));
        }

        if ($code === 'VND') {
            throw new HttpException(422, __('api.currency.cannot_delete_vnd'));
        }

        $this->currencyRepository->deactivate($id);
    }

    /**
     * @return list<array{id: int, name: string, amount: float}>
     */
    public function lookupActive(): array
    {
        return $this->currencyRepository->lookupActive();
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    public function enrichQuotationItems(array $items): array
    {
        return $this->currencyRepository->enrichQuotationItems($items);
    }

    public function toVndAmount(float $amount, string $currencyCode, ?float $storedRate = null): float
    {
        $code = strtoupper(trim($currencyCode));
        if ($code === '' || $code === 'VND') {
            return round($amount, 2);
        }

        $rate = $storedRate;
        if ($rate === null || $rate <= 0) {
            $rate = $this->currencyRepository->buyingRateForCode($currencyCode);
        }

        return round($amount * $rate, 2);
    }
}
