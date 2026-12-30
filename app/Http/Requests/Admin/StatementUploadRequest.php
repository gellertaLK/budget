<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StatementUploadRequest extends FormRequest
{
    public const int MAX_FILES = 12;

    /** @return array<string, array<int, ValidationRule|string>> */
    public function rules(): array
    {
        return [
            'files' => ['required', 'array', 'min:1', 'max:'.self::MAX_FILES],
            'files.*' => ['file', 'mimes:pdf', 'max:10240'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'files.required' => 'Válassz ki legalább egy PDF-kivonatot.',
            'files.max' => 'Egyszerre legfeljebb '.self::MAX_FILES.' fájl tölthető fel.',
            'files.*.mimes' => 'Csak PDF-fájl tölthető fel.',
            'files.*.max' => 'A fájl legfeljebb 10 MB lehet.',
            'files.*.file' => 'A fájl feltöltése nem sikerült.',
            'files.*.uploaded' => 'A fájl feltöltése nem sikerült.',
        ];
    }

    /**
     * The uploaded files' temp paths, in upload order; nothing is stored.
     *
     * @return list<string>
     */
    public function paths(): array
    {
        $paths = [];

        foreach ($this->file('files', []) as $file) {
            if (($path = $file->getRealPath()) !== false) {
                $paths[] = $path;
            }
        }

        return $paths;
    }
}
