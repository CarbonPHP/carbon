<?php

declare(strict_types=1);

/**
 * This file is part of the Carbon package.
 *
 * (c) Brian Nesbitt <brian@nesbot.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Carbon\Traits;

use Carbon\CarbonInterface;
use Carbon\Exceptions\UnknownUnitException;
use Carbon\WeekDay;
use DateInterval;
use Time\Duration;

/**
 * Trait Rounding.
 *
 * Round, ceil, floor units.
 *
 * Depends on the following methods:
 *
 * @method static copy()
 * @method static startOfWeek(int $weekStartsAt = null)
 */
trait Rounding
{
    use IntervalRounding;

    /**
     * Round the current instance at the given unit with given precision if specified and the given function.
     */
    public function roundUnit(
        string $unit,
        DateInterval|Duration|string|float|int $precision = 1,
        callable|string $function = 'round',
    ): static {
        $metaUnits = [
            // @call roundUnit
            'millennium' => [static::YEARS_PER_MILLENNIUM, 'year'],
            // @call roundUnit
            'century' => [static::YEARS_PER_CENTURY, 'year'],
            // @call roundUnit
            'decade' => [static::YEARS_PER_DECADE, 'year'],
            // @call roundUnit
            'quarter' => [static::MONTHS_PER_QUARTER, 'month'],
            // @call roundUnit
            'millisecond' => [1000, 'microsecond'],
        ];
        $normalizedUnit = static::singularUnit($unit);
        $ranges = array_merge(static::getRangesByUnit($this->daysInMonth), [
            // @call roundUnit
            'microsecond' => [0, 999999],
        ]);
        $factor = 1;

        if ($normalizedUnit === 'week') {
            $normalizedUnit = 'day';
            $precision *= static::DAYS_PER_WEEK;
        }

        if (isset($metaUnits[$normalizedUnit])) {
            [$factor, $normalizedUnit] = $metaUnits[$normalizedUnit];
        }

        $precision *= $factor;

        // How many of each unit make up the next one up. Only the steps with a
        // fixed size are listed: a month holds a varying number of days, so a
        // day precision is never carried into a month.
        $unitsPerNextUnit = [
            // @call roundUnit
            'microsecond' => [static::MICROSECONDS_PER_SECOND, 'second'],
            // @call roundUnit
            'second' => [static::SECONDS_PER_MINUTE, 'minute'],
            // @call roundUnit
            'minute' => [static::MINUTES_PER_HOUR, 'hour'],
            // @call roundUnit
            'hour' => [static::HOURS_PER_DAY, 'day'],
            // @call roundUnit
            'month' => [static::MONTHS_PER_YEAR, 'year'],
        ];

        // A numeric precision counts units of $normalizedUnit, and that unit has
        // a range it cannot leave, so a precision spanning the next unit up has
        // to be re-targeted there, the same way "week" becomes "day" above.
        if (\is_int($precision) || \is_float($precision)) {
            while (isset($unitsPerNextUnit[$normalizedUnit])) {
                [$span, $nextUnit] = $unitsPerNextUnit[$normalizedUnit];

                if ($precision < $span) {
                    break;
                }

                $precision /= $span;
                $normalizedUnit = $nextUnit;
            }
        }

        if (!isset($ranges[$normalizedUnit])) {
            throw new UnknownUnitException($unit);
        }

        $found = false;
        $arguments = null;
        $initialValue = null;
        $factor = $this->year < 0 ? -1 : 1;
        $smallerUnits = [];
        $minimumInc = null;

        foreach ($ranges as $unit => [$minimum, $maximum]) {
            if ($normalizedUnit === $unit) {
                $arguments = [$this->$unit, $minimum];
                $initialValue = $this->$unit;
                $found = true;

                continue;
            }

            if ($found) {
                $delta = $maximum + 1 - $minimum;
                $factor /= $delta;
                $inc = ($this->$unit - $minimum) * $factor;

                if ($inc !== 0.0) {
                    $minimumInc = $minimumInc ?? ($arguments[0] / pow(2, 52));

                    // If value is still the same when adding a non-zero increment/decrement,
                    // it means precision got lost in the addition
                    if (abs($inc) < $minimumInc) {
                        $inc = $minimumInc * ($inc < 0 ? -1 : 1);
                    }

                    // If greater than $precision, assume precision loss caused an overflow
                    if ($function !== 'floor'
                        || $precision != floor($precision)
                        || abs($arguments[0] + $inc - $initialValue) >= $precision
                    ) {
                        $arguments[0] += $inc;
                    }
                }

                $smallerUnits[$unit] = [$minimum, $delta];
            }
        }

        [$value, $minimum] = $arguments;
        $steps = ($value - $minimum) / $precision;

        // Prevent ceil from reading 6.000000000000001 as 7. Years are too big
        // compared to a microsecond to tell such an error from an actual one.
        if ($normalizedUnit !== 'year' && abs($steps - round($steps)) <= 4 * PHP_FLOAT_EPSILON * abs($steps)) {
            $steps = round($steps);
        }

        $roundedValue = $function($steps) * $precision + $minimum;
        // Prevent 1.9999999999 from being read as 1
        $tolerance = 1e-6;
        $normalizedValue = floor($roundedValue + $tolerance);
        $rest = max(0, $roundedValue - $normalizedValue);

        /** @var CarbonInterface $result */
        $result = $this;

        // What remains below $normalizedUnit (e.g. the half of 1.5 hours) goes to the smaller units
        foreach ($smallerUnits as $unit => [$minimum, $delta]) {
            $rest *= $delta;
            $value = floor($rest + $tolerance);
            $rest = max(0, $rest - $value);
            $result = $result->$unit((int) ($minimum + $value));
        }

        return $result->$normalizedUnit($normalizedValue);
    }

    /**
     * Truncate the current instance at the given unit with given precision if specified.
     */
    public function floorUnit(string $unit, DateInterval|Duration|string|float|int $precision = 1): static
    {
        return $this->roundUnit($unit, $precision, 'floor');
    }

    /**
     * Ceil the current instance at the given unit with given precision if specified.
     */
    public function ceilUnit(string $unit, DateInterval|Duration|string|float|int $precision = 1): static
    {
        return $this->roundUnit($unit, $precision, 'ceil');
    }

    /**
     * Round the current instance second with given precision if specified.
     */
    public function round(DateInterval|string|float|int $precision = 1, callable|string $function = 'round'): static
    {
        return $this->roundWith($precision, $function);
    }

    /**
     * Round the current instance second with given precision if specified.
     */
    public function floor(DateInterval|string|float|int $precision = 1): static
    {
        return $this->round($precision, 'floor');
    }

    /**
     * Ceil the current instance second with given precision if specified.
     */
    public function ceil(DateInterval|string|float|int $precision = 1): static
    {
        return $this->round($precision, 'ceil');
    }

    /**
     * Round the current instance week.
     *
     * @param WeekDay|int|null $weekStartsAt optional start allow you to specify the day of week to use to start the week
     */
    public function roundWeek(WeekDay|int|null $weekStartsAt = null): static
    {
        return $this->closest(
            $this->avoidMutation()->floorWeek($weekStartsAt),
            $this->avoidMutation()->ceilWeek($weekStartsAt),
        );
    }

    /**
     * Truncate the current instance week.
     *
     * @param WeekDay|int|null $weekStartsAt optional start allow you to specify the day of week to use to start the week
     */
    public function floorWeek(WeekDay|int|null $weekStartsAt = null): static
    {
        return $this->startOfWeek($weekStartsAt);
    }

    /**
     * Ceil the current instance week.
     *
     * @param WeekDay|int|null $weekStartsAt optional start allow you to specify the day of week to use to start the week
     */
    public function ceilWeek(WeekDay|int|null $weekStartsAt = null): static
    {
        if ($this->isMutable()) {
            $startOfWeek = $this->avoidMutation()->startOfWeek($weekStartsAt);

            return $startOfWeek != $this ?
                $this->startOfWeek($weekStartsAt)->addWeek() :
                $this;
        }

        $startOfWeek = $this->startOfWeek($weekStartsAt);

        return $startOfWeek != $this ?
            $startOfWeek->addWeek() :
            $this->avoidMutation();
    }
}
