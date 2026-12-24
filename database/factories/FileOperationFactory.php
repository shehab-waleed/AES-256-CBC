<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\FileOperationStatus;
use App\Enums\FileOperationType;
use App\Models\FileOperation;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<FileOperation>
 */
final class FileOperationFactory extends Factory
{
    protected $model = FileOperation::class;

    public function definition(): array
    {
        return [
            'operation' => fake()->randomElement(FileOperationType::cases()),
            'status' => fake()->randomElement(FileOperationStatus::cases()),
            'original_name' => fake()->word().'.txt',
            'original_size' => fake()->numberBetween(1, 1024),
            'original_extension' => 'txt',
            'output_name' => fake()->word().'.enc',
            'input_path' => Str::uuid()->toString(),
            'output_path' => Str::uuid()->toString(),
            'error_message' => null,
            'started_at' => null,
            'finished_at' => null,
            'downloaded_at' => null,
        ];
    }

    public function encrypt(): static
    {
        return $this->state(fn (): array => ['operation' => FileOperationType::Encrypt]);
    }

    public function decrypt(): static
    {
        return $this->state(fn (): array => ['operation' => FileOperationType::Decrypt]);
    }

    public function queued(): static
    {
        return $this->state(fn (): array => ['status' => FileOperationStatus::Queued]);
    }

    public function processing(): static
    {
        return $this->state(fn (): array => ['status' => FileOperationStatus::Processing]);
    }

    public function completed(): static
    {
        return $this->state(fn (): array => ['status' => FileOperationStatus::Completed]);
    }

    public function failed(): static
    {
        return $this->state(fn (): array => ['status' => FileOperationStatus::Failed]);
    }
}
