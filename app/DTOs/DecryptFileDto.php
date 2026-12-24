<?php

declare(strict_types=1);

namespace App\DTOs;

final readonly class DecryptFileDto
{
    public function __construct(
        public string $sourcePath,
        public string $destinationPath,
        public string $encryptionKey,
        public string $authenticationKey,
        public int $chunkSize,
    ) {
    }
}
