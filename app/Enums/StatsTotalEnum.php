<?php

namespace App\Enums;

use App\Services\Stats\Totals\DistanceTotal;
use App\Services\Stats\Totals\LiftedVolumeTotal;
use App\Services\Stats\Totals\SessionCountTotal;
use App\Services\Stats\Totals\SetCountTotal;
use App\Services\Stats\Totals\StatsTotal;
use App\Services\Stats\Totals\TrainingTimeTotal;

// every number in the totals block; a new number is a new StatsTotal class and a case here
enum StatsTotalEnum: string
{
    case Sessions = 'sessions';
    case Sets = 'sets';
    case VolumeKg = 'volume_kg';
    case DistanceM = 'distance_m';
    case DurationSeconds = 'duration_seconds';

    /** @return class-string<StatsTotal> */
    public function total(): string
    {
        return match ($this) {
            self::Sessions        => SessionCountTotal::class,
            self::Sets            => SetCountTotal::class,
            self::VolumeKg        => LiftedVolumeTotal::class,
            self::DistanceM       => DistanceTotal::class,
            self::DurationSeconds => TrainingTimeTotal::class,
        };
    }
}
