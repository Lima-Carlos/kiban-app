<?php

namespace App\Support\Payments;

use Carbon\CarbonImmutable;

/**
 * Splits a total into an optional down payment (entrada) and N installments, in cents: the installments are equal
 * and the last one takes the rounding, so the sum is always exactly the total (R$ 100,00 in 3x = 33,33 + 33,33 +
 * 33,34). Shared by the Campo quotes (shown to the customer) and the Caixa (the charges themselves).
 */
class Installments
{
    public const INTERVALS = ['monthly', 'biweekly', 'weekly'];

    public const MAX = 48;

    /**
     * @param  CarbonImmutable  $start  the day of the down payment (and of the first installment without one)
     * @param  CarbonImmutable|null  $firstDue  first installment after the down payment; null = one interval after
     *                                          the start when there is a down payment, the start itself otherwise
     * @return array<int, array{number: int, due_on: CarbonImmutable, amount_cents: int, down: bool}>
     */
    public static function split(int $totalCents, int $downCents, int $count, CarbonImmutable $start, ?CarbonImmutable $firstDue = null, string $interval = 'monthly'): array
    {
        $totalCents = max(0, $totalCents);
        $downCents = min($totalCents, max(0, $downCents));
        $rest = $totalCents - $downCents;
        $count = $rest > 0 ? max(1, min(self::MAX, $count)) : 0;
        $start = $start->startOfDay();
        $lines = [];

        if ($downCents > 0) {
            $lines[] = ['number' => 0, 'due_on' => $start, 'amount_cents' => $downCents, 'down' => true];
        }

        if ($count === 0) {
            return $lines;
        }

        $first = $firstDue?->startOfDay() ?? ($downCents > 0 ? static::step($start, $interval, 1) : $start);
        $each = intdiv($rest, $count);

        for ($i = 1; $i <= $count; $i++) {
            $lines[] = [
                'number' => $i,
                'due_on' => static::step($first, $interval, $i - 1),
                'amount_cents' => $i === $count ? $rest - $each * ($count - 1) : $each,
                'down' => false,
            ];
        }

        return $lines;
    }

    /** The down payment in cents from a percent of the total (rounded to the cent). */
    public static function percentOf(int $totalCents, float $percent): int
    {
        return (int) round($totalCents * max(0.0, min(100.0, $percent)) / 100);
    }

    /** n intervals after the date (monthly keeps the day, or the month's last day: 31/01 → 28/02). */
    public static function step(CarbonImmutable $date, string $interval, int $times): CarbonImmutable
    {
        return match ($interval) {
            'weekly' => $date->addWeeks($times),
            'biweekly' => $date->addDays(15 * $times),
            default => $date->addMonthsNoOverflow($times),
        };
    }
}
