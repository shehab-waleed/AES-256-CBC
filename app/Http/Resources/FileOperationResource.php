<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\FileOperation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property FileOperation $resource
 */
final class FileOperationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id,
            'operation' => $this->resource->operation->value,
            'status' => $this->resource->status->value,
            'original_name' => $this->resource->original_name,
            'original_size' => $this->resource->original_size,
            'original_extension' => $this->resource->original_extension,
            'output_name' => $this->resource->output_name,
            'error_message' => $this->resource->error_message,
            'started_at' => $this->resource->started_at?->toIso8601String(),
            'finished_at' => $this->resource->finished_at?->toIso8601String(),
            'downloaded_at' => $this->resource->downloaded_at?->toIso8601String(),
            'download_url' => $this->when(
                $this->resource->isDownloadable(),
                fn (): string => route('file-operations.download', $this->resource->id),
            ),
        ];
    }
}
