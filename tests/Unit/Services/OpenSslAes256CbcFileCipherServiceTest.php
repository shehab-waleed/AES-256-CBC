<?php

declare(strict_types=1);

use App\DTOs\DecryptFileDto;
use App\DTOs\EncryptFileDto;
use App\Exceptions\FileCipherException;
use App\Services\OpenSslAes256CbcFileCipherService;
use Illuminate\Filesystem\Filesystem;

const CipherTestChunkSize = 1024 * 1024;

function encryptCipherTestFile(
    string $sourcePath,
    string $destinationPath,
    string $encryptionKey,
    string $authenticationKey,
    int $chunkSize = CipherTestChunkSize,
): void {
    (new OpenSslAes256CbcFileCipherService())->encrypt(new EncryptFileDto(
        sourcePath: $sourcePath,
        destinationPath: $destinationPath,
        encryptionKey: $encryptionKey,
        authenticationKey: $authenticationKey,
        chunkSize: $chunkSize,
    ));
}

function decryptCipherTestFile(
    string $sourcePath,
    string $destinationPath,
    string $encryptionKey,
    string $authenticationKey,
    int $chunkSize = CipherTestChunkSize,
): void {
    (new OpenSslAes256CbcFileCipherService())->decrypt(new DecryptFileDto(
        sourcePath: $sourcePath,
        destinationPath: $destinationPath,
        encryptionKey: $encryptionKey,
        authenticationKey: $authenticationKey,
        chunkSize: $chunkSize,
    ));
}

beforeEach(function (): void {
    $this->encryptionKey = random_bytes(32);
    $this->authenticationKey = random_bytes(32);
    $this->directory = sys_get_temp_dir().'/cipher-test-'.bin2hex(random_bytes(8));
    mkdir($this->directory);

    $this->sourcePath = $this->directory.'/source';
    $this->encryptedPath = $this->directory.'/encrypted';
    $this->decryptedPath = $this->directory.'/decrypted';
});

afterEach(function (): void {
    (new Filesystem())->deleteDirectory($this->directory);
});

it('encrypts and decrypts files of different sizes', function (int $size, int $chunkSize): void {
    $sourceContent = $size === 0 ? '' : random_bytes($size);
    file_put_contents($this->sourcePath, $sourceContent);

    encryptCipherTestFile($this->sourcePath, $this->encryptedPath, $this->encryptionKey, $this->authenticationKey, $chunkSize);
    decryptCipherTestFile($this->encryptedPath, $this->decryptedPath, $this->encryptionKey, $this->authenticationKey, $chunkSize);

    expect(file_get_contents($this->decryptedPath))->toBe($sourceContent);
})->with([
    'empty file' => [0, CipherTestChunkSize],
    'one byte' => [1, CipherTestChunkSize],
    'fifteen bytes' => [15, CipherTestChunkSize],
    'one block' => [16, CipherTestChunkSize],
    'one block and one byte' => [17, CipherTestChunkSize],
    'one chunk' => [CipherTestChunkSize, CipherTestChunkSize],
    'one chunk and one byte' => [CipherTestChunkSize + 1, CipherTestChunkSize],
    'many small chunks' => [1000, 16],
    'many chunks ending on a chunk boundary' => [64, 32],
]);

it('produces the same ciphertext as a single openssl_encrypt call', function (): void {
    $plaintext = random_bytes(1000);
    file_put_contents($this->sourcePath, $plaintext);

    encryptCipherTestFile($this->sourcePath, $this->encryptedPath, $this->encryptionKey, $this->authenticationKey, 32);

    $encryptedContent = file_get_contents($this->encryptedPath);
    $initializationVector = substr($encryptedContent, 4, 16);
    $singleCallCiphertext = openssl_encrypt($plaintext, 'aes-256-cbc', $this->encryptionKey, OPENSSL_RAW_DATA, $initializationVector);

    expect(substr($encryptedContent, 0, 4))->toBe('SFE1');
    expect(substr($encryptedContent, 20, -32))->toBe($singleCallCiphertext);
});

it('rejects a modified encrypted file without writing any plaintext', function (int $modifiedByteOffset): void {
    file_put_contents($this->sourcePath, 'secret content');
    encryptCipherTestFile($this->sourcePath, $this->encryptedPath, $this->encryptionKey, $this->authenticationKey);

    $encryptedContent = file_get_contents($this->encryptedPath);
    $byteIndex = $modifiedByteOffset >= 0 ? $modifiedByteOffset : strlen($encryptedContent) + $modifiedByteOffset;
    $encryptedContent[$byteIndex] = chr(ord($encryptedContent[$byteIndex]) ^ 1);
    file_put_contents($this->encryptedPath, $encryptedContent);

    expect(fn () => decryptCipherTestFile($this->encryptedPath, $this->decryptedPath, $this->encryptionKey, $this->authenticationKey))
        ->toThrow(FileCipherException::class, 'The encrypted file is invalid or has been modified.');
    expect(file_exists($this->decryptedPath))->toBeFalse();
})->with([
    'initialization vector' => [10],
    'ciphertext' => [25],
    'authentication tag' => [-1],
]);

it('rejects decryption with a different authentication key', function (): void {
    file_put_contents($this->sourcePath, 'secret content');
    encryptCipherTestFile($this->sourcePath, $this->encryptedPath, $this->encryptionKey, $this->authenticationKey);

    expect(fn () => decryptCipherTestFile($this->encryptedPath, $this->decryptedPath, $this->encryptionKey, random_bytes(32)))
        ->toThrow(FileCipherException::class, 'The encrypted file is invalid or has been modified.');
});

it('rejects malformed encrypted files', function (string $content, string $message): void {
    file_put_contents($this->encryptedPath, $content);

    expect(fn () => decryptCipherTestFile($this->encryptedPath, $this->decryptedPath, $this->encryptionKey, $this->authenticationKey))
        ->toThrow(FileCipherException::class, $message);
})->with([
    'too short' => fn (): array => ['SFE1'.random_bytes(16), 'The encrypted file is invalid.'],
    'foreign format' => fn (): array => ['INVALID'.random_bytes(64), 'The file is not encrypted by this application.'],
    'ciphertext not block aligned' => fn (): array => ['SFE1'.random_bytes(16 + 31 + 32), 'The encrypted file is invalid.'],
]);

it('rejects an invalid cipher key', function (): void {
    file_put_contents($this->sourcePath, 'content');

    expect(fn () => encryptCipherTestFile($this->sourcePath, $this->encryptedPath, random_bytes(16), $this->authenticationKey))
        ->toThrow(FileCipherException::class, 'The cipher key must be 32 bytes.');
});

it('rejects a chunk size that is not a multiple of the block size', function (int $chunkSize): void {
    file_put_contents($this->sourcePath, 'content');

    expect(fn () => encryptCipherTestFile($this->sourcePath, $this->encryptedPath, $this->encryptionKey, $this->authenticationKey, $chunkSize))
        ->toThrow(FileCipherException::class, 'The cipher chunk size must be a multiple of 16 bytes.');
})->with([
    'zero' => [0],
    'not aligned' => [100],
]);
