<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\FileOperationEvent;
use App\Models\FileOperation;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class FileOperationEventStreamService
{
    /**
     * SSE stream for the operation status.
     *
     * Sends a status event when it changes, a heartbeat so proxies don't drop the idle
     * connection, and completed/failed at the end. The stream is capped by
     * file-operations.sse.max_stream_seconds so it doesn't hold a worker for the whole job,
     * EventSource reconnects by itself and gets the current status again.
     */
    public function stream(FileOperation $fileOperation): StreamedResponse
    {
        $heartbeatIntervalSeconds = (int) config('file-operations.sse.heartbeat_interval_seconds');
        $pollIntervalMicroseconds = (int) config('file-operations.sse.poll_interval_microseconds');
        $maxStreamSeconds = (int) config('file-operations.sse.max_stream_seconds');

        return new StreamedResponse(
            function () use ($fileOperation, $heartbeatIntervalSeconds, $pollIntervalMicroseconds, $maxStreamSeconds): void {
                $lastStatus = null;
                $streamStartedAt = microtime(true);
                $lastHeartbeatAt = $streamStartedAt;

                while (true) {
                    $fileOperation->refresh();
                    $status = $fileOperation->status;

                    if ($status !== $lastStatus) {
                        if ($fileOperation->isFinished()) {
                            $this->sendTerminalEvent($fileOperation);
                            break;
                        }

                        $this->sendStatusEvent($fileOperation);
                        $lastStatus = $status;
                    }

                    if (microtime(true) - $lastHeartbeatAt >= $heartbeatIntervalSeconds) {
                        $this->sendHeartbeatEvent();
                        $lastHeartbeatAt = microtime(true);
                    }

                    if (connection_aborted() === 1 || microtime(true) - $streamStartedAt >= $maxStreamSeconds) {
                        break;
                    }

                    usleep($pollIntervalMicroseconds);
                }
            },
            Response::HTTP_OK,
            [
                'Content-Type' => 'text/event-stream; charset=utf-8',
                'Cache-Control' => 'no-cache, no-transform',
                'X-Accel-Buffering' => 'no',
                'Connection' => 'keep-alive',
            ],
        );
    }

    private function sendStatusEvent(FileOperation $fileOperation): void
    {
        $this->sendEvent(FileOperationEvent::Status->value, [
            'id' => $fileOperation->id,
            'status' => $fileOperation->status->value,
        ]);
    }

    private function sendTerminalEvent(FileOperation $fileOperation): void
    {
        if ($fileOperation->isCompleted()) {
            $this->sendEvent(FileOperationEvent::Completed->value, [
                'id' => $fileOperation->id,
                'status' => $fileOperation->status->value,
                'download_url' => route('file-operations.download', $fileOperation->id),
                'output_name' => $fileOperation->output_name,
            ]);

            return;
        }

        $this->sendEvent(FileOperationEvent::Failed->value, [
            'id' => $fileOperation->id,
            'status' => $fileOperation->status->value,
            'message' => $fileOperation->error_message ?? 'The file operation could not be completed.',
        ]);
    }

    private function sendHeartbeatEvent(): void
    {
        $this->sendEvent(FileOperationEvent::Heartbeat->value, ['heartbeat' => true]);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function sendEvent(string $event, array $data): void
    {
        echo "event: {$event}\n";
        echo 'data: '.json_encode($data, JSON_UNESCAPED_SLASHES)."\n\n";

        if (ob_get_level() > 0) {
            ob_flush();
        }

        flush();
    }
}
