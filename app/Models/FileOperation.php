<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\FileOperationStatus;
use App\Enums\FileOperationType;
use App\Services\FileService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Symfony\Component\HttpFoundation\Response;

/**
 * @property string $id
 * @property \App\Enums\FileOperationType $operation
 * @property \App\Enums\FileOperationStatus $status
 * @property string $original_name
 * @property int $original_size
 * @property string|null $original_extension
 * @property string $output_name
 * @property string $input_path
 * @property string|null $output_path
 * @property string|null $error_message
 * @property \Carbon\CarbonInterface|null $started_at
 * @property \Carbon\CarbonInterface|null $finished_at
 * @property \Carbon\CarbonInterface|null $downloaded_at
 * @property \Carbon\CarbonInterface|null $created_at
 * @property \Carbon\CarbonInterface|null $updated_at
 */
final class FileOperation extends Model
{
    /** @use HasFactory<\Database\Factories\FileOperationFactory> */
    use HasFactory;
    use HasUuids;
    use Prunable;

    protected $fillable = [
        'operation',
        'status',
        'original_name',
        'original_size',
        'original_extension',
        'output_name',
        'input_path',
        'output_path',
        'error_message',
        'started_at',
        'finished_at',
        'downloaded_at',
    ];

    protected function casts(): array
    {
        return [
            'operation' => FileOperationType::class,
            'status' => FileOperationStatus::class,
            'original_size' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'downloaded_at' => 'datetime',
        ];
    }

    public static function createQueued(
        FileOperationType $operation,
        string $originalName,
        int $originalSize,
        ?string $originalExtension,
        string $outputName,
        string $inputPath,
    ): self {
        return self::create([
            'operation' => $operation,
            'status' => FileOperationStatus::Queued,
            'original_name' => $originalName,
            'original_size' => $originalSize,
            'original_extension' => $originalExtension,
            'output_name' => $outputName,
            'input_path' => $inputPath,
        ]);
    }

    public function startProcessing(): void
    {
        $this->update([
            'status' => FileOperationStatus::Processing,
            'started_at' => now(),
            'error_message' => null,
        ]);
    }

    public function completeProcessing(string $outputPath): void
    {
        $this->update([
            'status' => FileOperationStatus::Completed,
            'output_path' => $outputPath,
            'finished_at' => now(),
        ]);
    }

    public function failProcessing(string $errorMessage): void
    {
        $this->update([
            'status' => FileOperationStatus::Failed,
            'error_message' => $errorMessage,
            'finished_at' => now(),
        ]);
    }

    public function markAsDownloaded(): void
    {
        $this->update(['downloaded_at' => now()]);
    }

    /**
     * @phpstan-assert !null $this->output_path
     */
    public function ensureDownloadable(): void
    {
        abort_if(
            ! $this->isDownloadable(),
            Response::HTTP_CONFLICT,
            'The file operation is not completed.',
        );

        abort_if(
            $this->output_path === null || ! app(FileService::class)->exists($this->output_path),
            Response::HTTP_NOT_FOUND,
            'The processed file is no longer available.',
        );
    }

    public function isDownloadable(): bool
    {
        return $this->isCompleted()
            && $this->output_path !== null;
    }

    public function isCompleted(): bool
    {
        return $this->status === FileOperationStatus::Completed;
    }

    public function isFailed(): bool
    {
        return $this->status === FileOperationStatus::Failed;
    }

    public function isFinished(): bool
    {
        return $this->status->isFinished();
    }

    public function isEncrypt(): bool
    {
        return $this->operation === FileOperationType::Encrypt;
    }

    public function processedFilePath(): string
    {
        return $this->id.'-'.$this->operation->storageSuffix();
    }

    /**
     * Used by model:prune, anything older than file-operations.retention_hours gets removed.
     *
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return self::query()->where(
            'created_at',
            '<=',
            now()->subHours((int) config('file-operations.retention_hours')),
        );
    }

    /**
     * Remove the stored files before the row is deleted.
     */
    protected function pruning(): void
    {
        $fileService = app(FileService::class);
        $fileService->delete($this->input_path);
        $fileService->delete($this->processedFilePath());
    }
}
