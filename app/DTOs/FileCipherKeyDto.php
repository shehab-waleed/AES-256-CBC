<?php

declare(strict_types=1);

namespace App\DTOs;

final readonly class FileCipherKeyDto
{
    public function __construct(
        public string $encryptionKey,
        public string $authenticationKey,
    ) {
    }
}
