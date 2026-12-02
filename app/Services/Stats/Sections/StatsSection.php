<?php

namespace App\Services\Stats\Sections;

use App\Models\User;
use Carbon\CarbonInterface;

interface StatsSection
{
    // $now is "now" in the user's timezone: both the moment and the calendar day as the user sees it
    public function forUser(User $user, CarbonInterface $now): array;
}
