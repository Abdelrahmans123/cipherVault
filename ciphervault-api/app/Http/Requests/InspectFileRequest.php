<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class InspectFileRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Validate the tiny header slice uploaded to detect encrypted containers.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'header' => ['required', 'file', 'max:2'],
        ];
    }
}
