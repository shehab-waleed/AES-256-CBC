<?php

declare(strict_types=1);

use App\DTOs\DecryptFileDto;
use App\DTOs\EncryptFileDto;
use App\DTOs\FileCipherKeyDto;
use App\Exceptions\FileCipherException;
use App\Services\OpenSslAes256CbcFileCipherService;

const TestCipherKey = 'DfqQiOMscEbAN5zpcOuMhZWvHYbHCg97E+D3cj6u9hVpYZkVD1waqNgClIiHgSYFukDTOq/Sk5mUuOdJ7ODXIQ==';

function cipherFileKey(): FileCipherKeyDto
{
    $decodedKey = base64_decode(TestCipherKey, true);

    return new FileCipherKeyDto(
        encryptionKey: substr($decodedKey, 0, 32),
        authenticationKey: substr($decodedKey, 32, 32),
    );
}

function createCipherSourceFile(string $content): string
{
    $path = tempnam(sys_get_temp_dir(), 'cipher-source');
    file_put_contents($path, $content);

    return $path;
}

function createCipherDestinationFile(): string
{
    return tempnam(sys_get_temp_dir(), 'cipher-destination');
}

it('encrypts and decrypts files of different sizes', function (int $size): void {
    $service = new OpenSslAes256CbcFileCipherService();
    $fileCipherKey = cipherFileKey();
    $sourceContent = $size === 0 ? '' : random_bytes($size);
    $sourcePath = createCipherSourceFile($sourceContent);
    $encryptedPath = createCipherDestinationFile();
    $decryptedPath = createCipherDestinationFile();

    $service->encrypt(new EncryptFileDto(
        sourcePath: $sourcePath,
        destinationPath: $encryptedPath,
        encryptionKey: $fileCipherKey->encryptionKey,
        authenticationKey: $fileCipherKey->authenticationKey,
        chunkSize: 1024 * 1024,
    ));

    $service->decrypt(new DecryptFileDto(
        sourcePath: $encryptedPath,
        destinationPath: $decryptedPath,
        encryptionKey: $fileCipherKey->encryptionKey,
        authenticationKey: $fileCipherKey->authenticationKey,
        chunkSize: 1024 * 1024,
    ));

    expect(sha1_file($decryptedPath))->toBe(sha1_file($sourcePath));

    unlink($sourcePath);
    unlink($encryptedPath);
    unlink($decryptedPath);
})->with([
    'empty file' => [0],
    'one byte' => [1],
    'fifteen bytes' => [15],
    'one block' => [16],
    'one block and one byte' => [17],
    'one megabyte' => [1024 * 1024],
    'one megabyte and one byte' => [1024 * 1024 + 1],
]);

it('rejects a tampered encrypted file', function (): void {
    $service = new OpenSslAes256CbcFileCipherService();
    $fileCipherKey = cipherFileKey();
    $sourcePath = createCipherSourceFile('secret content');
    $encryptedPath = createCipherDestinationFile();
    $decryptedPath = createCipherDestinationFile();

    $service->encrypt(new EncryptFileDto(
        sourcePath: $sourcePath,
        destinationPath: $encryptedPath,
        encryptionKey: $fileCipherKey->encryptionKey,
        authenticationKey: $fileCipherKey->authenticationKey,
        chunkSize: 1024 * 1024,
    ));

    $encryptedContent = file_get_contents($encryptedPath);
    $encryptedContent[25] = chr((ord($encryptedContent[25]) + 1) % 256);
    file_put_contents($encryptedPath, $encryptedContent);

    expect(fn (): object => $service->decrypt(new DecryptFileDto(
        sourcePath: $encryptedPath,
        destinationPath: $decryptedPath,
        encryptionKey: $fileCipherKey->encryptionKey,
        authenticationKey: $fileCipherKey->authenticationKey,
        chunkSize: 1024 * 1024,
    )))->toThrow(FileCipherException::class);

    unlink($sourcePath);
    unlink($encryptedPath);
});

it('rejects a file that does not use the application format', function (): void {
    $service = new OpenSslAes256CbcFileCipherService();
    $fileCipherKey = cipherFileKey();
    $invalidPath = createCipherSourceFile('INVALID'.random_bytes(64));
    $decryptedPath = createCipherDestinationFile();

    expect(fn (): object => $service->decrypt(new DecryptFileDto(
        sourcePath: $invalidPath,
        destinationPath: $decryptedPath,
        encryptionKey: $fileCipherKey->encryptionKey,
        authenticationKey: $fileCipherKey->authenticationKey,
        chunkSize: 1024 * 1024,
    )))->toThrow(FileCipherException::class);

    unlink($invalidPath);
});

it('rejects an encrypted file whose ciphertext is not block aligned', function (): void {
    $service = new OpenSslAes256CbcFileCipherService();
    $fileCipherKey = cipherFileKey();
    $invalidPath = createCipherSourceFile('SFE1'.random_bytes(16).random_bytes(15).random_bytes(32));
    $decryptedPath = createCipherDestinationFile();

    expect(fn (): object => $service->decrypt(new DecryptFileDto(
        sourcePath: $invalidPath,
        destinationPath: $decryptedPath,
        encryptionKey: $fileCipherKey->encryptionKey,
        authenticationKey: $fileCipherKey->authenticationKey,
        chunkSize: 1024 * 1024,
    )))->toThrow(FileCipherException::class);

    unlink($invalidPath);
});
