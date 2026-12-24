<?php

declare(strict_types=1);

use App\Models\FileOperation;

it('sends a completed event immediately for a completed operation', function (): void {
    $fileOperation = FileOperation::factory()->completed()->create([
        'output_name' => 'document.enc',
    ]);

    $response = $this->get(route('file-operations.events', $fileOperation));

    $response->assertStatus(200);
    $response->assertHeader('Content-Type', 'text/event-stream; charset=utf-8');

    $streamContent = $response->streamedContent();

    expect($streamContent)->toContain('event: completed');
    expect($streamContent)->toContain('"status":"completed"');
    expect($streamContent)->toContain(route('file-operations.download', $fileOperation));
});

it('sends a failed event immediately for a failed operation', function (): void {
    $fileOperation = FileOperation::factory()->failed()->create([
        'error_message' => 'The encrypted file is invalid or has been modified.',
    ]);

    $response = $this->get(route('file-operations.events', $fileOperation));

    $response->assertStatus(200);

    $streamContent = $response->streamedContent();

    expect($streamContent)->toContain('event: failed');
    expect($streamContent)->toContain('"status":"failed"');
    expect($streamContent)->toContain('The encrypted file is invalid or has been modified.');
});

it('closes the stream of an unfinished operation after the maximum stream duration', function (): void {
    config([
        'file-operations.sse.max_stream_seconds' => 0,
        'file-operations.sse.poll_interval_microseconds' => 0,
    ]);

    $fileOperation = FileOperation::factory()->processing()->create();

    $streamContent = $this->get(route('file-operations.events', $fileOperation))->streamedContent();

    expect($streamContent)->toContain('event: status');
    expect($streamContent)->toContain('"status":"processing"');
    expect($streamContent)->not->toContain('event: completed');
});
