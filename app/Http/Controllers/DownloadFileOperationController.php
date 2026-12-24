<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\FileOperation;
use App\Services\FileService;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class DownloadFileOperationController extends Controller
{
    public function __construct(
        private readonly FileService $fileService,
    ) {
    }

    public function __invoke(FileOperation $fileOperation): StreamedResponse
    {
        $fileOperation->ensureDownloadable();
        $outputPath = $fileOperation->output_path;

        return response()->streamDownload(
            function () use ($fileOperation, $outputPath): void {
                $this->fileService->read($outputPath);
                $fileOperation->markAsDownloaded();
            },
            $fileOperation->output_name,
            ['Content-Type' => 'application/octet-stream'],
        );
    }
}
