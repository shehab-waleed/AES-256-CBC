<?php

declare(strict_types=1);

use App\Models\FileOperation;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function (): void {
    Storage::fake('file-operations');
});

it('returns 409 before the operation is completed', function (): void {
    $fileOperation = FileOperation::factory()->queued()->create();

    $this->get(route('file-operations.download', $fileOperation))
        ->assertStatus(409);
});

it('returns 404 when the processed file is missing', function (): void {
    $fileOperation = FileOperation::factory()->completed()->create(['output_path' => 'missing-output']);

    $this->get(route('file-operations.download', $fileOperation))
        ->assertStatus(404);
});

it('returns 404 when the operation does not exist', function (): void {
    $this->get(route('file-operations.download', Str::uuid()->toString()))
        ->assertStatus(404);
});

it('downloads a completed operation and keeps the output file', function (): void {
    $fileOperation = FileOperation::factory()->completed()->create([
        'output_name' => 'document.enc',
        'output_path' => 'operation-output',
    ]);

    Storage::disk('file-operations')->put($fileOperation->output_path, 'encrypted content');

    $response = $this->get(route('file-operations.download', $fileOperation));

    $response->assertStatus(200);
    $response->assertHeader('Content-Type', 'application/octet-stream');
    $response->assertDownload('document.enc');
    expect($response->streamedContent())->toBe('encrypted content');

    Storage::disk('file-operations')->assertExists($fileOperation->output_path);
    expect($fileOperation->fresh()->downloaded_at)->not->toBeNull();
});
