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

namespace Tests\CarbonPeriodImmutable;

use Carbon\CarbonPeriodImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\AbstractTestCase;

class ImmutableIntervalTest extends AbstractTestCase
{
    #[DataProvider('getIntervalChanges')]
    public function testIntervalChangeKeepsTheOriginalPeriod(callable $change): void
    {
        $period = CarbonPeriodImmutable::create('2024-01-01', '2 days', '2024-01-09');
        $changed = $change($period);

        $this->assertNotSame($period, $changed);
        $this->assertSame(2, $period->getDateInterval()->d);
        $this->assertSame(0, $period->getDateInterval()->h);
        $this->assertSame(0, $period->getDateInterval()->invert);
        $this->assertCount(5, $period->toArray());
    }

    public static function getIntervalChanges(): array
    {
        return [
            'days()' => [static fn (CarbonPeriodImmutable $period) => $period->days(3)],
            'hours()' => [static fn (CarbonPeriodImmutable $period) => $period->hours(5)],
            'setEndDate() before start' => [static fn (CarbonPeriodImmutable $period) => $period->setEndDate('2023-12-01')],
        ];
    }

    public function testResetDateInterval(): void
    {
        $period = CarbonPeriodImmutable::create('2024-01-01', '2 days', '2024-01-09')->resetDateInterval();

        $this->assertSame(1, $period->getDateInterval()->d);
        $this->assertCount(9, $period->toArray());
    }
}
