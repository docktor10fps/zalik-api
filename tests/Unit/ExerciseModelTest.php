<?php

namespace Tests\Unit;

use App\Enums\ExerciseMetricEnum;
use App\Models\Exercise;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ExerciseModelTest extends TestCase
{
    public function test_metrics_are_stored_as_a_list(): void
    {
        $exercise = new Exercise(['name' => 'Squat', 'metrics' => ['reps', 'weight_kg']]);

        $this->assertSame(['reps', 'weight_kg'], $exercise->metrics);
    }

    public function test_metric_rules_require_own_metrics_and_prohibit_the_rest(): void
    {
        $exercise = new Exercise(['name' => 'Squat', 'metrics' => ['reps', 'weight_kg']]);

        $rules = $exercise->metricRules();

        $this->assertSame(['reps', 'weight_kg', 'distance_m', 'duration_seconds'], array_keys($rules));
        $this->assertSame(ExerciseMetricEnum::Reps->rules(), $rules['reps']);
        $this->assertSame(ExerciseMetricEnum::WeightKg->rules(), $rules['weight_kg']);
        $this->assertSame(['prohibited'], $rules['distance_m']);
        $this->assertSame(['prohibited'], $rules['duration_seconds']);
    }

    /** @return array<string, array{0: list<string>, 1: ExerciseMetricEnum}> */
    public static function recordMetrics(): array
    {
        return [
            'weight beats reps'            => [['reps', 'weight_kg'], ExerciseMetricEnum::WeightKg],
            'weight beats everything'      => [['duration_seconds', 'reps', 'distance_m', 'weight_kg'], ExerciseMetricEnum::WeightKg],
            'distance beats duration'      => [['duration_seconds', 'distance_m'], ExerciseMetricEnum::DistanceM],
            'reps beat duration'           => [['duration_seconds', 'reps'], ExerciseMetricEnum::Reps],
            'only reps'                    => [['reps'], ExerciseMetricEnum::Reps],
            'only duration'                => [['duration_seconds'], ExerciseMetricEnum::DurationSeconds],
        ];
    }

    /** @param list<string> $metrics */
    #[DataProvider('recordMetrics')]
    public function test_record_metric_is_the_best_ranked_one(array $metrics, ExerciseMetricEnum $expected): void
    {
        $this->assertSame($expected, (new Exercise(['name' => 'Any', 'metrics' => $metrics]))->recordMetric());
    }
}
