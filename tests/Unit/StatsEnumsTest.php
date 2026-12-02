<?php

namespace Tests\Unit;

use App\Enums\StatsPeriodEnum;
use App\Enums\StatsSectionEnum;
use App\Enums\StatsTotalEnum;
use App\Services\Stats\Sections\StatsSection;
use App\Services\Stats\Totals\StatsTotal;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class StatsEnumsTest extends TestCase
{
    public function test_month_starts_at_midnight_on_the_first_in_the_given_timezone(): void
    {
        $now = Carbon::parse('2026-12-17 15:30:00', 'Europe/Kyiv');

        $start = StatsPeriodEnum::Month->startsAt($now);

        $this->assertSame('2026-12-01 00:00:00', $start->toDateTimeString());
        $this->assertSame('Europe/Kyiv', $start->getTimezone()->getName());
        // midnight in Kyiv (UTC+2) is two hours before midnight UTC, i.e. still the previous day there
        $this->assertSame('2026-11-30 22:00:00', $start->copy()->utc()->toDateTimeString());
    }

    public function test_month_start_does_not_change_the_given_moment(): void
    {
        $now = Carbon::parse('2026-12-17 15:30:00', 'Europe/Kyiv');

        StatsPeriodEnum::Month->startsAt($now);

        $this->assertSame('2026-12-17 15:30:00', $now->toDateTimeString());
    }

    public function test_all_time_has_no_lower_bound(): void
    {
        $this->assertNull(StatsPeriodEnum::AllTime->startsAt(Carbon::now()));
    }

    public function test_period_keys_are_stable(): void
    {
        $this->assertSame(['month', 'all_time'], array_map(fn (StatsPeriodEnum $period) => $period->value, StatsPeriodEnum::cases()));
    }

    public function test_every_section_is_a_stats_section(): void
    {
        $this->assertSame(['activity', 'totals', 'records'], array_map(fn (StatsSectionEnum $section) => $section->value, StatsSectionEnum::cases()));

        foreach (StatsSectionEnum::cases() as $section) {
            $this->assertInstanceOf(StatsSection::class, app($section->section()), $section->value);
        }
    }

    public function test_every_total_is_a_stats_total(): void
    {
        $this->assertSame(
            ['sessions', 'sets', 'volume_kg', 'distance_m', 'duration_seconds'],
            array_map(fn (StatsTotalEnum $total) => $total->value, StatsTotalEnum::cases()),
        );

        foreach (StatsTotalEnum::cases() as $total) {
            $this->assertInstanceOf(StatsTotal::class, app($total->total()), $total->value);
        }
    }
}
