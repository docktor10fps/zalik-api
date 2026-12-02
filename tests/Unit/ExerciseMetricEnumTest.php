<?php

namespace Tests\Unit;

use App\Enums\ExerciseMetricEnum;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ExerciseMetricEnumTest extends TestCase
{
    private function passes(ExerciseMetricEnum $metric, mixed $value): bool
    {
        return Validator::make(['value' => $value], ['value' => $metric->rules()])->passes();
    }

    /** @return array<string, array{0: ExerciseMetricEnum, 1: mixed}> */
    public static function acceptedValues(): array
    {
        return [
            'one rep'             => [ExerciseMetricEnum::Reps, 1],
            'a million reps'      => [ExerciseMetricEnum::Reps, 1000000],
            'weight zero'         => [ExerciseMetricEnum::WeightKg, 0],
            'whole weight'        => [ExerciseMetricEnum::WeightKg, 100],
            'weight with a half'  => [ExerciseMetricEnum::WeightKg, 0.5],
            'weight 2 decimals'   => [ExerciseMetricEnum::WeightKg, 100.25],
            'weight at the limit' => [ExerciseMetricEnum::WeightKg, 9999.99],
            'distance'            => [ExerciseMetricEnum::DistanceM, 5000],
            'duration'            => [ExerciseMetricEnum::DurationSeconds, 60],
        ];
    }

    #[DataProvider('acceptedValues')]
    public function test_valid_values_pass(ExerciseMetricEnum $metric, mixed $value): void
    {
        $this->assertTrue($this->passes($metric, $value));
    }

    /** @return array<string, array{0: ExerciseMetricEnum, 1: mixed}> */
    public static function rejectedValues(): array
    {
        return [
            'zero reps'             => [ExerciseMetricEnum::Reps, 0],
            'negative reps'         => [ExerciseMetricEnum::Reps, -1],
            'fractional reps'       => [ExerciseMetricEnum::Reps, 1.5],
            'text reps'             => [ExerciseMetricEnum::Reps, 'abc'],
            'too many reps'         => [ExerciseMetricEnum::Reps, 1000001],
            'missing reps'          => [ExerciseMetricEnum::Reps, null],
            'negative weight'       => [ExerciseMetricEnum::WeightKg, -0.01],
            'weight, 3 decimals'    => [ExerciseMetricEnum::WeightKg, 10.555],
            'weight over the limit' => [ExerciseMetricEnum::WeightKg, 10000],
            'text weight'           => [ExerciseMetricEnum::WeightKg, 'heavy'],
            'missing weight'        => [ExerciseMetricEnum::WeightKg, null],
            'zero distance'         => [ExerciseMetricEnum::DistanceM, 0],
            'zero duration'         => [ExerciseMetricEnum::DurationSeconds, 0],
        ];
    }

    #[DataProvider('rejectedValues')]
    public function test_invalid_values_fail(ExerciseMetricEnum $metric, mixed $value): void
    {
        $this->assertFalse($this->passes($metric, $value));
    }

    public function test_every_metric_is_required(): void
    {
        foreach (ExerciseMetricEnum::cases() as $metric) {
            $this->assertContains('required', $metric->rules(), "{$metric->value} must be required");
        }
    }

    public function test_metric_values_match_the_database_columns(): void
    {
        $this->assertSame(
            ['reps', 'weight_kg', 'distance_m', 'duration_seconds'],
            array_map(fn (ExerciseMetricEnum $metric) => $metric->value, ExerciseMetricEnum::cases()),
        );
    }

    public function test_record_rank_orders_weight_then_distance_then_reps_then_duration(): void
    {
        $sorted = collect(ExerciseMetricEnum::cases())
            ->sortBy(fn (ExerciseMetricEnum $metric) => $metric->recordRank())
            ->values()
            ->all();

        $this->assertSame([
            ExerciseMetricEnum::WeightKg,
            ExerciseMetricEnum::DistanceM,
            ExerciseMetricEnum::Reps,
            ExerciseMetricEnum::DurationSeconds,
        ], $sorted);
    }

    public function test_record_ranks_are_unique(): void
    {
        $ranks = array_map(fn (ExerciseMetricEnum $metric) => $metric->recordRank(), ExerciseMetricEnum::cases());

        $this->assertCount(count($ranks), array_unique($ranks));
    }
}
