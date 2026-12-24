<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class FileService
{
    public function store(UploadedFile $uploadedFile, string $fileName): string
    {
        $storedPath = $uploadedFile->storeAs('', $fileName, $this->diskName());

        if ($storedPath === false) {
            throw new RuntimeException('Unable to store the uploaded file.');
        }

        return $storedPath;
    }

    public function delete(string $path): void
    {
        if (blank($path)) {
            return;
        }

        $this->disk()->delete($path);
    }

    public function exists(string $path): bool
    {
        return filled($path) && $this->disk()->exists($path);
    }

    public function path(string $path): string
    {
        return $this->disk()->path($path);
    }

    public function read(string $path): void
    {
        readfile($this->path($path));
    }

    private function disk(): Filesystem
    {
        return Storage::disk($this->diskName());
    }

    private function diskName(): string
    {
        return (string) config('file-operations.disk');
    }
}
