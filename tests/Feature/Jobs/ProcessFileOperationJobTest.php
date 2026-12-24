<?php

declare(strict_types=1);

use App\DTOs\EncryptFileDto;
use App\DTOs\FileCipherKeyDto;
use App\Jobs\ProcessFileOperationJob;
use App\Models\FileOperation;
use App\Services\FileCipherKeyProvider;
use App\Services\FileService;
use App\Services\OpenSslAes256CbcFileCipherService;
use Illuminate\Support\Facades\Storage;

const JobTestCipherKey = 'DfqQiOMscEbAN5zpcOuMhZWvHYbHCg97E+D3cj6u9hVpYZkVD1waqNgClIiHgSYFukDTOq/Sk5mUuOdJ7ODXIQ==';

function jobCipherKey(): FileCipherKeyDto
{
    $decodedKey = base64_decode(JobTestCipherKey, true);

    return new FileCipherKeyDto(
        encryptionKey: substr($decodedKey, 0, 32),
        authenticationKey: substr($decodedKey, 32, 32),
    );
}

beforeEach(function (): void {
    Storage::fake('file-operations');
});

it('encrypts a queued file operation', function (): void {
    $fileOperation = FileOperation::factory()->encrypt()->queued()->create([
        'input_path' => 'operation-input',
    ]);

    Storage::disk('file-operations')->put($fileOperation->input_path, 'plain content');

    (new ProcessFileOperationJob($fileOperation->id))->handle(
        new OpenSslAes256CbcFileCipherService(),
        new FileCipherKeyProvider(),
        new FileService(),
    );

    $updatedFileOperation = $fileOperation->fresh();

    expect($updatedFileOperation->status->value)->toBe('completed');
    expect($updatedFileOperation->output_path)->toBe($fileOperation->id.'-encrypted');
    Storage::disk('file-operations')->assertMissing($fileOperation->input_path);
    Storage::disk('file-operations')->assertExists($updatedFileOperation->output_path);
});

it('decrypts a queued encrypted file operation', function (): void {
    $cipherKey = jobCipherKey();
    $sourcePath = tempnam(sys_get_temp_dir(), 'cipher-job-source');
    $encryptedPath = tempnam(sys_get_temp_dir(), 'cipher-job-encrypted');

    file_put_contents($sourcePath, 'plain content');

    (new OpenSslAes256CbcFileCipherService())->encrypt(new EncryptFileDto(
        sourcePath: $sourcePath,
        destinationPath: $encryptedPath,
        encryptionKey: $cipherKey->encryptionKey,
        authenticationKey: $cipherKey->authenticationKey,
        chunkSize: 1024 * 1024,
    ));

    $fileOperation = FileOperation::factory()->decrypt()->queued()->create([
        'input_path' => 'operation-input',
    ]);

    Storage::disk('file-operations')->put(
        $fileOperation->input_path,
        file_get_contents($encryptedPath),
    );

    (new ProcessFileOperationJob($fileOperation->id))->handle(
        new OpenSslAes256CbcFileCipherService(),
        new FileCipherKeyProvider(),
        new FileService(),
    );

    $updatedFileOperation = $fileOperation->fresh();

    expect($updatedFileOperation->status->value)->toBe('completed');
    expect($updatedFileOperation->output_path)->toBe($fileOperation->id.'-decrypted');
    Storage::disk('file-operations')->assertMissing($fileOperation->input_path);
    Storage::disk('file-operations')->assertExists($updatedFileOperation->output_path);

    unlink($sourcePath);
    unlink($encryptedPath);
});

it('marks an invalid encrypted file as failed and cleans up stored files', function (): void {
    $fileOperation = FileOperation::factory()->decrypt()->queued()->create([
        'input_path' => 'operation-input',
    ]);

    Storage::disk('file-operations')->put($fileOperation->input_path, 'invalid encrypted content');

    (new ProcessFileOperationJob($fileOperation->id))->handle(
        new OpenSslAes256CbcFileCipherService(),
        new FileCipherKeyProvider(),
        new FileService(),
    );

    $updatedFileOperation = $fileOperation->fresh();

    expect($updatedFileOperation->status->value)->toBe('failed');
    expect($updatedFileOperation->error_message)->toBe('The encrypted file is invalid.');
    Storage::disk('file-operations')->assertMissing($fileOperation->input_path);
    Storage::disk('file-operations')->assertMissing($fileOperation->id.'-decrypted');
});
