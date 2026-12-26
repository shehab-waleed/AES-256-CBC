<?php

declare(strict_types=1);

use App\Jobs\ProcessFileOperationJob;
use App\Models\FileOperation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('file-operations');
});

it('stores an encrypt operation and dispatches the queue job', function (): void {
    Queue::fake();

    $uploadedFile = UploadedFile::fake()->create('document.txt', 100);

    $response = $this->postJson(route('file-operations.store'), [
        'file' => $uploadedFile,
        'operation' => 'encrypt',
        'output_name' => 'document.enc',
    ]);

    $operationId = $response->json('data.id');
    $fileOperation = FileOperation::query()->findOrFail($operationId);

    $response->assertStatus(202);
    $response->assertJsonPath('data.operation', 'encrypt');
    $response->assertJsonPath('data.status', 'queued');
    $response->assertJsonPath('data.original_name', 'document.txt');
    $response->assertJsonPath('data.output_name', 'document.enc');

    expect($fileOperation->original_size)->toBe($uploadedFile->getSize());
    Storage::disk('file-operations')->assertExists($fileOperation->input_path);

    Queue::assertPushed(
        ProcessFileOperationJob::class,
        fn (ProcessFileOperationJob $job): bool => $job->fileOperationId === $fileOperation->id,
    );
});

it('returns 422 when required fields are missing', function (): void {
    $response = $this->postJson(route('file-operations.store'), []);

    $response->assertStatus(422);
    $response->assertJsonValidationErrors(['file', 'operation', 'output_name']);
});

it('returns 422 when the operation is invalid', function (): void {
    $uploadedFile = UploadedFile::fake()->create('document.txt', 10);

    $response = $this->postJson(route('file-operations.store'), [
        'file' => $uploadedFile,
        'operation' => 'sign',
        'output_name' => 'document.enc',
    ]);

    $response->assertStatus(422);
    $response->assertJsonValidationErrors(['operation']);
});

it('accepts any file extension for the uploaded file and the output name', function (): void {
    Queue::fake();

    $uploadedFile = UploadedFile::fake()->create('deploy.sh', 10);

    $response = $this->postJson(route('file-operations.store'), [
        'file' => $uploadedFile,
        'operation' => 'encrypt',
        'output_name' => 'deploy.php',
    ]);

    $response->assertStatus(202);
    $response->assertJsonPath('data.output_name', 'deploy.php');
});

it('returns 422 when the output name contains a path separator', function (): void {
    $uploadedFile = UploadedFile::fake()->create('document.txt', 10);

    $response = $this->postJson(route('file-operations.store'), [
        'file' => $uploadedFile,
        'operation' => 'encrypt',
        'output_name' => '../document.enc',
    ]);

    $response->assertStatus(422);
    $response->assertJsonValidationErrors(['output_name']);
});

it('returns 422 when the output name contains a control character', function (): void {
    $uploadedFile = UploadedFile::fake()->create('document.txt', 10);

    $response = $this->postJson(route('file-operations.store'), [
        'file' => $uploadedFile,
        'operation' => 'encrypt',
        'output_name' => "document\n.enc",
    ]);

    $response->assertStatus(422);
    $response->assertJsonValidationErrors(['output_name']);
});

it('returns 422 when the file exceeds the configured upload size', function (): void {
    config(['file-cipher.max_upload_kilobytes' => 1]);
    $uploadedFile = UploadedFile::fake()->create('large.txt', 2);

    $response = $this->postJson(route('file-operations.store'), [
        'file' => $uploadedFile,
        'operation' => 'encrypt',
        'output_name' => 'large.enc',
    ]);

    $response->assertStatus(422);
    $response->assertJsonValidationErrors(['file']);
});
