<?php

declare(strict_types=1);

namespace App\Services;

use App\DTOs\FileCipherKeyDto;
use App\Exceptions\FileCipherException;
use Illuminate\Support\Facades\Config;

/**
 * FILE_CIPHER_KEY is 64 random bytes, base64 encoded.
 * First 32 bytes are the AES key and the last 32 are the HMAC key, so encryption
 * and signing never use the same key.
 */
final class FileCipherKeyProvider
{
    private const EncodedKeyLength = 64;

    private const EncryptionKeyLength = 32;

    private const AuthenticationKeyLength = 32;

    public function provide(): FileCipherKeyDto
    {
        $encodedKey = Config::get('file-cipher.key');

        if (! is_string($encodedKey) || $encodedKey === '') {
            throw new FileCipherException('The file cipher key is not configured.');
        }

        $decodedKey = base64_decode($encodedKey, true);

        if ($decodedKey === false || strlen($decodedKey) !== self::EncodedKeyLength) {
            throw new FileCipherException(sprintf('The file cipher key must be a base64 encoded %d byte key.', self::EncodedKeyLength));
        }

        return new FileCipherKeyDto(
            encryptionKey: substr($decodedKey, 0, self::EncryptionKeyLength),
            authenticationKey: substr($decodedKey, self::EncryptionKeyLength, self::AuthenticationKeyLength),
        );
    }
}
