<?php

namespace App\Services\Stats;

use App\Enums\StatsSectionEnum;
use App\Models\User;
use App\Services\Stats\Sections\StatsSection;

class StatsService
{
    // takes any user, so a friend's profile can reuse it once friends exist
    public function forUser(User $user): array
    {
        $now = now(config('app.user_timezone'));
        $stats = [];

        foreach (StatsSectionEnum::cases() as $section) {
            /** @var StatsSection $source */
            $source = app($section->section());

            $stats[$section->value] = $source->forUser($user, $now);
        }

        return $stats;
    }
}
