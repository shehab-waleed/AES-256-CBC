<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\FileOperation;
use App\Services\FileOperationEventStreamService;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class StreamFileOperationEventsController extends Controller
{
    public function __construct(
        private readonly FileOperationEventStreamService $fileOperationEventStreamService,
    ) {
    }

    public function __invoke(FileOperation $fileOperation): StreamedResponse
    {
        return $this->fileOperationEventStreamService->stream($fileOperation);
    }
}
