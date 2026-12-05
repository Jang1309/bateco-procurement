<?php

namespace App\Services\Inventory;

use Carbon\CarbonImmutable;

class InventoryChemicalCalculationService
{
    /**
     * @param  array<string, mixed>  $line
     * @return array{total_quantity: ?string, total_net_weight: ?string, remaining_days: ?int, expiry_status: ?string}
     */
    public function calculate(array $line): array
    {
        $full = $this->numeric($line['full_package_quantity'] ?? null);
        $partial = $this->numeric($line['partial_package_quantity'] ?? null);
        $weight = $this->numeric($line['net_weight_per_unit'] ?? null);
        $partialWeight = $this->numeric($line['partial_net_weight'] ?? null);
        $remaining = $this->remainingDays($line['expiry_date'] ?? null, $line['counting_date'] ?? null);

        return [
            'total_quantity' => $this->add($full, $partial),
            'total_net_weight' => $this->netWeight($weight, $full, $partial, $partialWeight),
            'remaining_days' => $remaining,
            'expiry_status' => $this->expiryStatus(
                trim((string) ($line['item_name'] ?? '')),
                $line['expiry_date'] ?? null,
                $line['counting_date'] ?? null,
                $remaining,
            ),
        ];
    }

    public function numeric(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_bool($value) || is_array($value)) {
            return null;
        }
        if (is_int($value)) {
            return (string) $value;
        }
        if (is_float($value)) {
            $text = rtrim(rtrim(number_format($value, 8, '.', ''), '0'), '.');

            return $text === '' ? '0' : $text;
        }

        $text = trim((string) $value);
        if ($text === '' || ! is_numeric($text)) {
            return null;
        }
        if (str_contains(strtolower($text), 'e')) {
            return null;
        }

        if (! str_contains($text, '.')) {
            return ltrim($text, '+');
        }

        [$whole, $fraction] = explode('.', $text, 2);
        $whole = ltrim($whole, '+');
        $fraction = rtrim($fraction, '0');

        return $fraction === '' ? ($whole === '' ? '0' : $whole) : $whole.'.'.$fraction;
    }

    private function add(?string $left, ?string $right): ?string
    {
        if ($left === null || $right === null) {
            return null;
        }

        return $this->trimScale(bcadd($left, $right, 6));
    }

    private function netWeight(?string $unitWeight, ?string $full, ?string $partial, ?string $partialWeight): ?string
    {
        if ($unitWeight === null || $full === null || $partial === null || $partialWeight === null) {
            return null;
        }

        return $this->trimScale(bcadd(bcmul($full, $unitWeight, 6), $partialWeight, 6));
    }

    public function remainingDays(mixed $expiry, mixed $counting): ?int
    {
        $expiryDay = $this->day($expiry);
        $countingDay = $this->day($counting);
        if ($expiryDay === null || $countingDay === null) {
            return null;
        }

        return (int) $countingDay->diffInDays($expiryDay, false);
    }

    public function expiryStatus(string $itemName, mixed $expiry, mixed $counting, ?int $remainingDays): ?string
    {
        if ($itemName === '') {
            return null;
        }
        if ($this->day($expiry) === null) {
            return 'CHƯA XÁC ĐỊNH';
        }
        if ($this->day($counting) === null || $remainingDays === null) {
            return null;
        }
        if ($remainingDays < 0) {
            return 'HẾT HẠN';
        }
        if ($remainingDays <= 30) {
            return 'CẢNH BÁO KHẨN';
        }
        if ($remainingDays <= 90) {
            return 'SẮP HẾT HẠN';
        }
        if ($remainingDays <= 180) {
            return 'CẦN THEO DÕI';
        }

        return 'CÒN HẠN';
    }

    private function day(mixed $value): ?CarbonImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }
        $text = $value instanceof \DateTimeInterface
            ? $value->format('Y-m-d')
            : substr(trim((string) $value), 0, 10);
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $text);

        return $day instanceof CarbonImmutable ? $day : null;
    }

    private function trimScale(string $value): string
    {
        if (! str_contains($value, '.')) {
            return $value;
        }
        $trimmed = rtrim(rtrim($value, '0'), '.');

        return $trimmed === '' ? '0' : $trimmed;
    }
}
