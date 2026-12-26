<?php

namespace App\Http\Requests;

use App\Models\ReplenImport;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UploadReplenRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', ReplenImport::class);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['file' => ['bail', 'required', 'file', 'extensions:xlsx', 'max:10240']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.required' => __('Choose the replen or loading plan Excel file.'),
            'file.extensions' => __('Upload an .xlsx file. Open other files in Excel and save them as .xlsx first.'),
            'file.uploaded' => __('This file is larger than the server accepts now, which is :size. Ask the admin to raise upload_max_filesize in php.ini.', ['size' => ini_get('upload_max_filesize')]),
            'file.max' => __('The file can be at most 10 MB.'),
        ];
    }
}
