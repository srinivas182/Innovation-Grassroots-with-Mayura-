<?php

namespace App\Modules\Investing\Statements;

use Illuminate\Support\Carbon;

/**
 * A South African tax year (year of assessment): 1 March to the end of February, named by the year
 * it ends in. Tax year 2027 runs from 1 March 2026 to 28 February 2027.
 */
final class TaxYear
{
    public function __construct(public readonly int $year) {}

    public static function containing(Carbon $date): self
    {
        $local = $date->copy()->setTimezone('Africa/Johannesburg');

        return new self($local->month >= 3 ? $local->year + 1 : $local->year);
    }

    public static function current(): self
    {
        return self::containing(now());
    }

    public function start(): Carbon
    {
        return Carbon::create($this->year - 1, 3, 1, 0, 0, 0, 'Africa/Johannesburg') ?? throw new \RuntimeException('Bad tax year');
    }

    public function end(): Carbon
    {
        return $this->start()->addYear()->subSecond();
    }

    public function label(): string
    {
        return 'Tax year '.$this->year.' (1 March '.($this->year - 1).' to '.$this->end()->format('j F Y').')';
    }

    public function isComplete(): bool
    {
        return $this->end()->isPast();
    }
}
