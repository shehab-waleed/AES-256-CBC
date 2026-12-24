<?php

declare(strict_types=1);

use App\Enums\FileOperationStatus;
use App\Models\FileOperation;
use Illuminate\Support\Facades\Storage;

it('starts processing', function (): void {
    $fileOperation = FileOperation::factory()->queued()->create();

    $fileOperation->startProcessing();
    $updatedFileOperation = $fileOperation->fresh();

    expect($updatedFileOperation->status)->toBe(FileOperationStatus::Processing);
    expect($updatedFileOperation->started_at)->not->toBeNull();
    expect($updatedFileOperation->error_message)->toBeNull();
});

it('completes processing', function (): void {
    $fileOperation = FileOperation::factory()->processing()->create();

    $fileOperation->completeProcessing('operation-output');
    $updatedFileOperation = $fileOperation->fresh();

    expect($updatedFileOperation->status)->toBe(FileOperationStatus::Completed);
    expect($updatedFileOperation->output_path)->toBe('operation-output');
    expect($updatedFileOperation->finished_at)->not->toBeNull();
});

it('fails processing', function (): void {
    $fileOperation = FileOperation::factory()->processing()->create();

    $fileOperation->failProcessing('The uploaded file is no longer available.');
    $updatedFileOperation = $fileOperation->fresh();

    expect($updatedFileOperation->status)->toBe(FileOperationStatus::Failed);
    expect($updatedFileOperation->error_message)->toBe('The uploaded file is no longer available.');
    expect($updatedFileOperation->finished_at)->not->toBeNull();
});

it('marks the operation as downloaded', function (): void {
    $fileOperation = FileOperation::factory()->completed()->create();

    $fileOperation->markAsDownloaded();

    expect($fileOperation->fresh()->downloaded_at)->not->toBeNull();
});

it('determines whether the operation is downloadable', function (bool $isDownloadable): void {
    $fileOperation = FileOperation::factory()->completed()->create([
        'output_path' => $isDownloadable ? 'operation-output' : null,
    ]);

    expect($fileOperation->isDownloadable())->toBe($isDownloadable);
})->with([
    'with output' => [true],
    'without output' => [false],
]);

it('knows whether the operation encrypts', function (): void {
    $encryptOperation = FileOperation::factory()->encrypt()->create();
    $decryptOperation = FileOperation::factory()->decrypt()->create();

    expect($encryptOperation->isEncrypt())->toBeTrue();
    expect($decryptOperation->isEncrypt())->toBeFalse();
});

it('builds the processed file path', function (): void {
    $encryptOperation = FileOperation::factory()->encrypt()->create();
    $decryptOperation = FileOperation::factory()->decrypt()->create();

    expect($encryptOperation->processedFilePath())->toBe($encryptOperation->id.'-encrypted');
    expect($decryptOperation->processedFilePath())->toBe($decryptOperation->id.'-decrypted');
});

it('prunes operations older than the retention window together with their files', function (): void {
    Storage::fake('file-operations');
    config(['file-operations.retention_hours' => 24]);

    $expiredOperation = FileOperation::factory()->completed()->create(['created_at' => now()->subHours(25)]);
    $recentOperation = FileOperation::factory()->completed()->create(['created_at' => now()->subHours(23)]);

    foreach ([$expiredOperation, $recentOperation] as $fileOperation) {
        Storage::disk('file-operations')->put($fileOperation->input_path, 'input');
        Storage::disk('file-operations')->put($fileOperation->processedFilePath(), 'output');
    }

    $this->artisan('model:prune', ['--model' => [FileOperation::class]])->assertSuccessful();

    expect(FileOperation::query()->find($expiredOperation->id))->toBeNull();
    expect(FileOperation::query()->find($recentOperation->id))->not->toBeNull();
    Storage::disk('file-operations')->assertMissing($expiredOperation->input_path);
    Storage::disk('file-operations')->assertMissing($expiredOperation->processedFilePath());
    Storage::disk('file-operations')->assertExists($recentOperation->input_path);
    Storage::disk('file-operations')->assertExists($recentOperation->processedFilePath());
});
