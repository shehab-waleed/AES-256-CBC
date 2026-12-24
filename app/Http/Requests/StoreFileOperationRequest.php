<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\FileOperationType;
use App\Rules\SafeFileName;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreFileOperationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string|object>>
     */
    public function rules(): array
    {
        return [
            'file' => [
                'required',
                'file',
                'max:'.config('file-cipher.max_upload_kilobytes'),
            ],
            'operation' => [
                'required',
                'string',
                Rule::enum(FileOperationType::class),
            ],
            'output_name' => [
                'required',
                'string',
                'max:'.config('file-operations.output_name_max_length'),
                new SafeFileName(),
            ],
        ];
    }
}
