<?php

declare(strict_types=1);

namespace App\DTOs;

final readonly class FileCipherResultDto
{
    public function __construct(
        public string $outputPath,
        public int $inputBytes,
        public int $outputBytes,
        public float $durationInMilliseconds,
        public string $cipherName,
    ) {
    }
}
