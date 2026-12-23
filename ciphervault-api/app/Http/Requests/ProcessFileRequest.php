<?php

namespace App\Http\Requests;

use App\Services\Encryption\UploadLimit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProcessFileRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $isEncrypting = $this->input('operation') === 'encrypt';

        return [
            'operation' => ['required', 'string', Rule::in(['encrypt', 'decrypt'])],
            // Any file type is intentionally accepted per task requirements.
            'file' => ['required', 'file', 'max:'.$this->maxUploadKb()],
            'passphrase' => $isEncrypting
                ? ['required', 'string', 'min:8', 'max:1024', 'confirmed']
                : ['required', 'string', 'min:1', 'max:1024'],
            'output_filename' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * Custom validation messages tailored for clear user feedback.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        $maxMb = round($this->maxUploadKb() / 1024, 1);

        return [
            'file.required' => 'Please select a file to process.',
            'file.max' => "The selected file exceeds the server upload limit of {$maxMb} MB.",
            'passphrase.required' => 'Please enter a passphrase.',
            'passphrase.min' => 'Passphrases for encryption must be at least 8 characters long.',
            'passphrase.confirmed' => 'The passphrase confirmation does not match.',
        ];
    }

    private function maxUploadKb(): int
    {
        $appMaxKb = (int) config('encryption.max_file_size_kb');

        return $this->input('operation') === 'decrypt'
            ? UploadLimit::effectiveMaxEncryptedKb($appMaxKb)
            : UploadLimit::effectiveMaxKb($appMaxKb);
    }
}
