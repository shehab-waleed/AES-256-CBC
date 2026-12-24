<?php

declare(strict_types=1);

namespace App\Contracts;

use App\DTOs\DecryptFileDto;
use App\DTOs\EncryptFileDto;
use App\DTOs\FileCipherResultDto;

interface FileCipherService
{
    public function encrypt(EncryptFileDto $dto): FileCipherResultDto;

    public function decrypt(DecryptFileDto $dto): FileCipherResultDto;
}
