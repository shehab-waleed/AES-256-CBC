<?php

declare(strict_types=1);

use App\Contracts\FileCipherService;
use App\DTOs\EncryptFileDto;
use App\Enums\FileOperationStatus;
use App\Jobs\ProcessFileOperationJob;
use App\Models\FileOperation;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('file-operations');
});

it('encrypts a file and decrypts it back to the original content', function (): void {
    $encryptOperation = FileOperation::factory()->encrypt()->queued()->create(['input_path' => 'plain-input']);
    Storage::disk('file-operations')->put('plain-input', 'plain content');

    ProcessFileOperationJob::dispatchSync($encryptOperation->id);

    $encryptOperation->refresh();
    $encryptedContent = Storage::disk('file-operations')->get($encryptOperation->output_path);

    expect($encryptOperation->status)->toBe(FileOperationStatus::Completed);
    expect($encryptedContent)->not->toContain('plain content');
    Storage::disk('file-operations')->assertMissing('plain-input');

    $decryptOperation = FileOperation::factory()->decrypt()->queued()->create(['input_path' => 'encrypted-input']);
    Storage::disk('file-operations')->put('encrypted-input', $encryptedContent);

    ProcessFileOperationJob::dispatchSync($decryptOperation->id);

    $decryptOperation->refresh();

    expect($decryptOperation->status)->toBe(FileOperationStatus::Completed);
    expect(Storage::disk('file-operations')->get($decryptOperation->output_path))->toBe('plain content');
    Storage::disk('file-operations')->assertMissing('encrypted-input');
});

it('marks an invalid encrypted file as failed and cleans up stored files', function (): void {
    $fileOperation = FileOperation::factory()->decrypt()->queued()->create(['input_path' => 'operation-input']);
    Storage::disk('file-operations')->put('operation-input', 'invalid encrypted content');

    ProcessFileOperationJob::dispatchSync($fileOperation->id);

    $fileOperation->refresh();

    expect($fileOperation->status)->toBe(FileOperationStatus::Failed);
    expect($fileOperation->error_message)->toBe('The encrypted file is invalid.');
    Storage::disk('file-operations')->assertMissing('operation-input');
    Storage::disk('file-operations')->assertMissing($fileOperation->processedFilePath());
});

it('marks the operation as failed when the uploaded file is missing', function (): void {
    $fileOperation = FileOperation::factory()->encrypt()->queued()->create(['input_path' => 'missing-input']);

    ProcessFileOperationJob::dispatchSync($fileOperation->id);

    $fileOperation->refresh();

    expect($fileOperation->status)->toBe(FileOperationStatus::Failed);
    expect($fileOperation->error_message)->toBe('The uploaded file is no longer available.');
});

it('rethrows unexpected errors, removes partial output, and marks the operation as failed', function (): void {
    $fileOperation = FileOperation::factory()->encrypt()->queued()->create(['input_path' => 'operation-input']);
    Storage::disk('file-operations')->put('operation-input', 'plain content');

    $this->mock(FileCipherService::class)
        ->shouldReceive('encrypt')
        ->andReturnUsing(function (EncryptFileDto $dto): never {
            file_put_contents($dto->destinationPath, 'partial output');

            throw new RuntimeException('Unexpected disk failure.');
        });

    expect(fn () => ProcessFileOperationJob::dispatchSync($fileOperation->id))
        ->toThrow(RuntimeException::class, 'Unexpected disk failure.');

    $fileOperation->refresh();

    expect($fileOperation->status)->toBe(FileOperationStatus::Failed);
    expect($fileOperation->error_message)->toBe('The file operation failed after all retry attempts because of an unexpected server error.');
    Storage::disk('file-operations')->assertMissing('operation-input');
    Storage::disk('file-operations')->assertMissing($fileOperation->processedFilePath());
});

it('does not change a completed operation when failed is called', function (): void {
    $fileOperation = FileOperation::factory()->completed()->create();

    (new ProcessFileOperationJob($fileOperation->id))->failed(new RuntimeException('Late failure.'));

    expect($fileOperation->fresh()->status)->toBe(FileOperationStatus::Completed);
});
