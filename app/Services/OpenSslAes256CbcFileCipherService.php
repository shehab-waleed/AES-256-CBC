<?php

declare(strict_types=1);

namespace App\Services;

use App\Contracts\FileCipherService;
use App\DTOs\DecryptFileDto;
use App\DTOs\EncryptFileDto;
use App\DTOs\FileCipherResultDto;
use App\Exceptions\FileCipherException;
use Throwable;

/**
 * AES-256-CBC file encryption on top of the OpenSSL extension.
 *
 * Output format: "SFE1" (4 bytes) + IV (16) + ciphertext + HMAC-SHA256 (32).
 *
 * Files are read in chunks to keep memory flat. The last ciphertext block of each chunk
 * is used as the IV of the next one, so the result is the same as encrypting in one go.
 * OpenSSL padding is turned off because it would pad every chunk, we add PKCS#7
 * ourselves on the last chunk only.
 *
 * CBC alone can't detect tampering, so header + ciphertext are signed with
 * HMAC-SHA256 (encrypt-then-MAC) using a separate key.
 */
final class OpenSslAes256CbcFileCipherService implements FileCipherService
{
    private const CipherName = 'aes-256-cbc';

    private const Magic = 'SFE1';

    private const BlockSize = 16;

    private const HeaderLength = 20;

    private const HmacLength = 32;

    private const KeyLength = 32;

    private const HashAlgorithm = 'sha256';

    /**
     * @throws FileCipherException on invalid keys/chunk size or read/write errors
     */
    public function encrypt(EncryptFileDto $dto): FileCipherResultDto
    {
        $this->assertCipherKey($dto->encryptionKey);
        $this->assertCipherKey($dto->authenticationKey);
        $this->assertChunkSize($dto->chunkSize);

        $startedAt = hrtime(true);
        $inputBytes = $this->assertReadableFile($dto->sourcePath);
        $source = fopen($dto->sourcePath, 'rb');

        if ($source === false) {
            throw new FileCipherException('Unable to open the source file for encryption.');
        }

        $destination = fopen($dto->destinationPath, 'wb');

        if ($destination === false) {
            fclose($source);
            throw new FileCipherException('Unable to open the destination file for encryption.');
        }

        try {
            $initializationVector = random_bytes(self::BlockSize);
            $header = self::Magic.$initializationVector;
            $this->writeToDestination($destination, $header);

            $hashContext = hash_init(self::HashAlgorithm, HASH_HMAC, $dto->authenticationKey);
            hash_update($hashContext, $header);

            $currentInitializationVector = $initializationVector;

            while (! feof($source)) {
                $plaintextChunk = fread($source, $dto->chunkSize);

                if ($plaintextChunk === false) {
                    throw new FileCipherException('Unable to read the source file for encryption.');
                }

                $reachedEndOfFile = feof($source);

                if (! $reachedEndOfFile && strlen($plaintextChunk) % self::BlockSize !== 0) {
                    throw new FileCipherException(sprintf('The encryption chunk size must be a multiple of %d bytes.', self::BlockSize));
                }

                if ($reachedEndOfFile) {
                    $plaintextChunk = $this->addPkcs7Padding($plaintextChunk);
                }

                $ciphertextChunk = openssl_encrypt(
                    $plaintextChunk,
                    self::CipherName,
                    $dto->encryptionKey,
                    OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING,
                    $currentInitializationVector,
                );

                if ($ciphertextChunk === false) {
                    throw new FileCipherException('OpenSSL was unable to encrypt the file.');
                }

                $this->writeToDestination($destination, $ciphertextChunk);
                hash_update($hashContext, $ciphertextChunk);
                $currentInitializationVector = substr($ciphertextChunk, -self::BlockSize);
            }

            $authenticationTag = hash_final($hashContext, true);
            $this->writeToDestination($destination, $authenticationTag);

            $outputBytes = ftell($destination);

            if ($outputBytes === false) {
                throw new FileCipherException('Unable to determine the encrypted file size.');
            }

            fclose($source);
            fclose($destination);

            return new FileCipherResultDto(
                outputPath: $dto->destinationPath,
                inputBytes: $inputBytes,
                outputBytes: $outputBytes,
                durationInMilliseconds: (hrtime(true) - $startedAt) / 1_000_000,
                cipherName: self::CipherName,
            );
        } catch (Throwable $exception) {
            $this->discardPartialOutput($source, $destination, $dto->destinationPath);

            throw $exception;
        }
    }

    /**
     * Checks the HMAC over the whole file first, then decrypts.
     * This reads the file twice, but we never write plaintext from a file that was changed.
     *
     * @throws FileCipherException if the file is malformed, was modified, or can't be read/written
     */
    public function decrypt(DecryptFileDto $dto): FileCipherResultDto
    {
        $this->assertCipherKey($dto->encryptionKey);
        $this->assertCipherKey($dto->authenticationKey);
        $this->assertChunkSize($dto->chunkSize);

        $startedAt = hrtime(true);
        $inputBytes = $this->assertReadableFile($dto->sourcePath);
        $source = fopen($dto->sourcePath, 'rb');

        if ($source === false) {
            throw new FileCipherException('Unable to open the source file for decryption.');
        }

        $destination = null;

        try {
            if ($inputBytes < self::HeaderLength + self::BlockSize + self::HmacLength) {
                throw new FileCipherException('The encrypted file is invalid.');
            }

            $header = fread($source, self::HeaderLength);

            if ($header === false || strlen($header) !== self::HeaderLength) {
                throw new FileCipherException('The encrypted file header is invalid.');
            }

            if (! str_starts_with($header, self::Magic)) {
                throw new FileCipherException('The file is not encrypted by this application.');
            }

            $initializationVector = substr($header, strlen(self::Magic), self::BlockSize);
            $ciphertextLength = $inputBytes - self::HeaderLength - self::HmacLength;

            if ($ciphertextLength % self::BlockSize !== 0) {
                throw new FileCipherException('The encrypted file is invalid.');
            }

            $hashContext = hash_init(self::HashAlgorithm, HASH_HMAC, $dto->authenticationKey);
            hash_update($hashContext, $header);

            $remainingBytes = $ciphertextLength;

            while ($remainingBytes > 0) {
                $bytesToRead = min($dto->chunkSize, $remainingBytes);
                $ciphertextChunk = fread($source, $bytesToRead);

                if ($ciphertextChunk === false || strlen($ciphertextChunk) !== $bytesToRead) {
                    throw new FileCipherException('Unable to read the encrypted file.');
                }

                hash_update($hashContext, $ciphertextChunk);
                $remainingBytes -= $bytesToRead;
            }

            $computedAuthenticationTag = hash_final($hashContext, true);
            $storedAuthenticationTag = fread($source, self::HmacLength);

            if (
                $storedAuthenticationTag === false
                || strlen($storedAuthenticationTag) !== self::HmacLength
                || ! hash_equals($computedAuthenticationTag, $storedAuthenticationTag)
            ) {
                throw new FileCipherException('The encrypted file is invalid or has been modified.');
            }

            fseek($source, self::HeaderLength);

            $destination = fopen($dto->destinationPath, 'wb');

            if ($destination === false) {
                throw new FileCipherException('Unable to open the destination file for decryption.');
            }

            $currentInitializationVector = $initializationVector;
            $remainingBytes = $ciphertextLength;

            while ($remainingBytes > 0) {
                $bytesToRead = min($dto->chunkSize, $remainingBytes);
                $isFinalChunk = $bytesToRead === $remainingBytes;
                $ciphertextChunk = fread($source, $bytesToRead);

                if ($ciphertextChunk === false || strlen($ciphertextChunk) !== $bytesToRead) {
                    throw new FileCipherException('Unable to read the encrypted file.');
                }

                $plaintextChunk = openssl_decrypt(
                    $ciphertextChunk,
                    self::CipherName,
                    $dto->encryptionKey,
                    OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING,
                    $currentInitializationVector,
                );

                if ($plaintextChunk === false) {
                    throw new FileCipherException('OpenSSL was unable to decrypt the file.');
                }

                if ($isFinalChunk) {
                    $plaintextChunk = $this->removePkcs7Padding($plaintextChunk);
                }

                $this->writeToDestination($destination, $plaintextChunk);
                $currentInitializationVector = substr($ciphertextChunk, -self::BlockSize);
                $remainingBytes -= $bytesToRead;
            }

            $outputBytes = ftell($destination);

            if ($outputBytes === false) {
                throw new FileCipherException('Unable to determine the decrypted file size.');
            }

            fclose($source);
            fclose($destination);

            return new FileCipherResultDto(
                outputPath: $dto->destinationPath,
                inputBytes: $inputBytes,
                outputBytes: $outputBytes,
                durationInMilliseconds: (hrtime(true) - $startedAt) / 1_000_000,
                cipherName: self::CipherName,
            );
        } catch (Throwable $exception) {
            $this->discardPartialOutput($source, $destination, $dto->destinationPath);

            throw $exception;
        }
    }

    private function assertCipherKey(string $key): void
    {
        if (strlen($key) !== self::KeyLength) {
            throw new FileCipherException(sprintf('The cipher key must be %d bytes.', self::KeyLength));
        }
    }

    /**
     * @phpstan-assert positive-int $chunkSize
     */
    private function assertChunkSize(int $chunkSize): void
    {
        if ($chunkSize < self::BlockSize || $chunkSize % self::BlockSize !== 0) {
            throw new FileCipherException(sprintf('The cipher chunk size must be a multiple of %d bytes.', self::BlockSize));
        }
    }

    private function assertReadableFile(string $path): int
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new FileCipherException('The source file is not readable.');
        }

        $size = filesize($path);

        if ($size === false) {
            throw new FileCipherException('Unable to determine the source file size.');
        }

        return $size;
    }

    /**
     * fwrite can write less than asked (full disk for example), treat that as a failure.
     *
     * @param resource $destination
     */
    private function writeToDestination($destination, string $data): void
    {
        if (fwrite($destination, $data) !== strlen($data)) {
            throw new FileCipherException('Unable to write the destination file.');
        }
    }

    /**
     * Don't leave a half-written file behind when something fails.
     *
     * @param resource $source
     * @param resource|false|null $destination
     */
    private function discardPartialOutput($source, $destination, string $destinationPath): void
    {
        if (is_resource($source)) {
            fclose($source);
        }

        if (is_resource($destination)) {
            fclose($destination);
        }

        if (file_exists($destinationPath)) {
            unlink($destinationPath);
        }
    }

    private function addPkcs7Padding(string $plaintext): string
    {
        $paddingLength = self::BlockSize - (strlen($plaintext) % self::BlockSize);

        return $plaintext.str_repeat(chr($paddingLength), $paddingLength);
    }

    /**
     * Checks and removes the PKCS#7 padding from the last chunk.
     */
    private function removePkcs7Padding(string $plaintext): string
    {
        $plaintextLength = strlen($plaintext);

        if ($plaintextLength === 0 || $plaintextLength % self::BlockSize !== 0) {
            throw new FileCipherException('The decrypted block is invalid.');
        }

        $paddingLength = ord($plaintext[$plaintextLength - 1]);

        if ($paddingLength < 1 || $paddingLength > self::BlockSize) {
            throw new FileCipherException('The decrypted padding is invalid.');
        }

        for ($paddingIndex = $plaintextLength - $paddingLength; $paddingIndex < $plaintextLength; $paddingIndex++) {
            if (ord($plaintext[$paddingIndex]) !== $paddingLength) {
                throw new FileCipherException('The decrypted padding is invalid.');
            }
        }

        return substr($plaintext, 0, $plaintextLength - $paddingLength);
    }
}
