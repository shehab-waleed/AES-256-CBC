<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\DTOs\CreateFileOperationDto;
use App\Enums\FileOperationType;
use App\Http\Requests\StoreFileOperationRequest;
use App\Http\Resources\FileOperationResource;
use App\Services\FileOperationService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class StoreFileOperationController extends Controller
{
    public function __construct(
        private readonly FileOperationService $fileOperationService,
    ) {
    }

    public function __invoke(StoreFileOperationRequest $request): JsonResponse
    {
        $fileOperation = $this->fileOperationService->create(
            new CreateFileOperationDto(
                operation: FileOperationType::from($request->validated('operation')),
                uploadedFile: $request->file('file'),
                outputName: $request->validated('output_name'),
            ),
        );

        return FileOperationResource::make($fileOperation)
            ->response()
            ->setStatusCode(Response::HTTP_ACCEPTED);
    }
}
