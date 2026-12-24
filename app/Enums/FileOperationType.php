<?php

declare(strict_types=1);

namespace App\Enums;

enum FileOperationType: string
{
    case Encrypt = 'encrypt';
    case Decrypt = 'decrypt';

    public function storageSuffix(): string
    {
        return match ($this) {
            self::Encrypt => 'encrypted',
            self::Decrypt => 'decrypted',
        };
    }
}
