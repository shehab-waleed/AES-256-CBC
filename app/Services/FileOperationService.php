<?php

declare(strict_types=1);

namespace App\Services;

use App\DTOs\CreateFileOperationDto;
use App\Jobs\ProcessFileOperationJob;
use App\Models\FileOperation;
use Illuminate\Support\Str;
use Throwable;

final class FileOperationService
{
    public function __construct(
        private readonly FileService $fileService,
    ) {
    }

    public function create(CreateFileOperationDto $dto): FileOperation
    {
        $uploadedFile = $dto->uploadedFile;
        $originalExtension = strtolower($uploadedFile->getClientOriginalExtension());
        $inputPath = $this->fileService->store($uploadedFile, Str::uuid7()->toString());

        try {
            $fileOperation = FileOperation::createQueued(
                operation: $dto->operation,
                originalName: $uploadedFile->getClientOriginalName(),
                originalSize: $uploadedFile->getSize(),
                originalExtension: $originalExtension === '' ? null : $originalExtension,
                outputName: $dto->outputName,
                inputPath: $inputPath,
            );
        } catch (Throwable $exception) {
            $this->fileService->delete($inputPath);

            throw $exception;
        }

        ProcessFileOperationJob::dispatch($fileOperation->id);

        return $fileOperation;
    }
}
