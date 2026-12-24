<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Contracts\FileCipherService;
use App\DTOs\DecryptFileDto;
use App\DTOs\EncryptFileDto;
use App\Exceptions\FileCipherException;
use App\Models\FileOperation;
use App\Services\FileCipherKeyProvider;
use App\Services\FileService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Does the actual encrypt/decrypt for a file operation.
 *
 * Cipher errors (bad or tampered file) fail right away, retrying won't fix them.
 * Anything else is rethrown so the queue retries, failed() handles the last attempt.
 */
final class ProcessFileOperationJob implements ShouldQueue
{
    use Queueable;

    public int $tries;

    public int $timeout;

    public function __construct(public readonly string $fileOperationId)
    {
        $this->tries = (int) config('file-operations.job.tries');
        $this->timeout = (int) config('file-operations.job.timeout');
    }

    public function handle(
        FileCipherService $fileCipherService,
        FileCipherKeyProvider $keyProvider,
        FileService $fileService,
    ): void {
        $fileOperation = FileOperation::query()->findOrFail($this->fileOperationId);
        $fileOperation->startProcessing();

        $inputPath = $fileOperation->input_path;
        $outputPath = $fileOperation->processedFilePath();

        if (! $fileService->exists($inputPath)) {
            $fileOperation->failProcessing('The uploaded file is no longer available.');

            return;
        }

        try {
            $fileCipherKey = $keyProvider->provide();
            $chunkSize = (int) config('file-cipher.chunk_size');
            $sourcePath = $fileService->path($inputPath);
            $destinationPath = $fileService->path($outputPath);
            memory_reset_peak_usage();

            if ($fileOperation->isEncrypt()) {
                $fileCipherResult = $fileCipherService->encrypt(new EncryptFileDto(
                    sourcePath: $sourcePath,
                    destinationPath: $destinationPath,
                    encryptionKey: $fileCipherKey->encryptionKey,
                    authenticationKey: $fileCipherKey->authenticationKey,
                    chunkSize: $chunkSize,
                ));
            } else {
                $fileCipherResult = $fileCipherService->decrypt(new DecryptFileDto(
                    sourcePath: $sourcePath,
                    destinationPath: $destinationPath,
                    encryptionKey: $fileCipherKey->encryptionKey,
                    authenticationKey: $fileCipherKey->authenticationKey,
                    chunkSize: $chunkSize,
                ));
            }

            Log::info('File operation processed', [
                'id' => $fileOperation->id,
                'operation' => $fileOperation->operation->value,
                'cipher' => $fileCipherResult->cipherName,
                'input_bytes' => $fileCipherResult->inputBytes,
                'output_bytes' => $fileCipherResult->outputBytes,
                'duration_ms' => round($fileCipherResult->durationInMilliseconds, 2),
                'peak_memory_mb' => round(memory_get_peak_usage() / 1024 / 1024, 2),
            ]);

            $fileService->delete($inputPath);
            $fileOperation->completeProcessing($outputPath);
        } catch (FileCipherException $exception) {
            report($exception);
            $fileService->delete($inputPath);
            $fileService->delete($outputPath);
            $fileOperation->failProcessing($exception->getMessage());
        } catch (Throwable $exception) {
            $fileService->delete($outputPath);

            throw $exception;
        }
    }

    /**
     * Last attempt failed: clean up the files and mark the operation as failed.
     */
    public function failed(?Throwable $exception): void
    {
        $fileOperation = FileOperation::query()->find($this->fileOperationId);

        if ($fileOperation === null || $fileOperation->isCompleted()) {
            return;
        }

        $fileService = app(FileService::class);
        $fileService->delete($fileOperation->input_path);
        $fileService->delete($fileOperation->processedFilePath());

        $message = $exception instanceof FileCipherException
            ? $exception->getMessage()
            : 'The file operation failed after all retry attempts because of an unexpected server error.';

        $fileOperation->failProcessing($message);
    }
}
