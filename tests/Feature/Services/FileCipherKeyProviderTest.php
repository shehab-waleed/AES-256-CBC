<?php

declare(strict_types=1);

use App\Exceptions\FileCipherException;
use App\Services\FileCipherKeyProvider;

it('splits the configured key into separate encryption and authentication keys', function (): void {
    $rawKey = random_bytes(64);
    config(['file-cipher.key' => base64_encode($rawKey)]);

    $fileCipherKey = (new FileCipherKeyProvider())->provide();

    expect($fileCipherKey->encryptionKey)->toBe(substr($rawKey, 0, 32));
    expect($fileCipherKey->authenticationKey)->toBe(substr($rawKey, 32, 32));
});

it('rejects a missing or invalid key', function (?string $configuredKey, string $message): void {
    config(['file-cipher.key' => $configuredKey]);

    expect(fn () => (new FileCipherKeyProvider())->provide())
        ->toThrow(FileCipherException::class, $message);
})->with([
    'missing' => [null, 'The file cipher key is not configured.'],
    'empty' => ['', 'The file cipher key is not configured.'],
    'not base64' => ['not base64 !', 'The file cipher key must be a base64 encoded 64 byte key.'],
    'too short' => [base64_encode(str_repeat('k', 32)), 'The file cipher key must be a base64 encoded 64 byte key.'],
]);
