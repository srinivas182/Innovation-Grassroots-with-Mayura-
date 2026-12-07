<?php

namespace App\Modules\Ventures\Support;

/**
 * A simple 12-month forecast. The numbers are calculated here, never by the AI;
 * the AI only writes the explanation.
 */
final class Forecast
{
    /**
     * @param  array{price: float|int, customers: int, growth: float|int, fixed_costs: float|int, cost_per_customer: float|int}  $in
     * @return list<array{month: int, customers: int, revenue: int, costs: int, profit: int, cumulative: int}>
     */
    public static function calculate(array $in): array
    {
        $rows = [];
        $cumulative = 0;
        $customers = (float) $in['customers'];
        for ($month = 1; $month <= 12; $month++) {
            if ($month > 1) {
                $customers *= 1 + ((float) $in['growth'] / 100);
            }
            $count = (int) round($customers);
            $revenue = (int) round($count * (float) $in['price']);
            $costs = (int) round((float) $in['fixed_costs'] + $count * (float) $in['cost_per_customer']);
            $profit = $revenue - $costs;
            $cumulative += $profit;
            $rows[] = ['month' => $month, 'customers' => $count, 'revenue' => $revenue, 'costs' => $costs, 'profit' => $profit, 'cumulative' => $cumulative];
        }

        return $rows;
    }

    /** @param list<array{month: int, customers: int, revenue: int, costs: int, profit: int, cumulative: int}> $rows */
    public static function asText(array $rows): string
    {
        $lines = ['Month | Customers | Revenue (R) | Costs (R) | Profit (R) | Cumulative (R)'];
        foreach ($rows as $r) {
            $lines[] = implode(' | ', [$r['month'], $r['customers'], $r['revenue'], $r['costs'], $r['profit'], $r['cumulative']]);
        }

        return implode("\n", $lines);
    }
}
