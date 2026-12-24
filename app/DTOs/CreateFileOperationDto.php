<?php

declare(strict_types=1);

namespace App\DTOs;

use App\Enums\FileOperationType;
use Illuminate\Http\UploadedFile;

final readonly class CreateFileOperationDto
{
    public function __construct(
        public FileOperationType $operation,
        public UploadedFile $uploadedFile,
        public string $outputName,
    ) {
    }
}
