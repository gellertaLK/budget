<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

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

    /** The server (nginx, php.ini) accepts 20 MB per request, so the files share it. */
    public const int MAX_TOTAL_KB = 20480;

    /** @return array<int, \Closure> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $total = 0;

            $files = $this->file('files');

            foreach (is_array($files) ? $files : [] as $file) {
                $total += (int) $file->getSize();
            }

            if ($total > self::MAX_TOTAL_KB * 1024) {
                $validator->errors()->add('files', 'A fájlok együtt legfeljebb 20 MB-osak lehetnek.');
            }
        }];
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

        $files = $this->file('files');

        foreach (is_array($files) ? $files : [] as $file) {
            if (($path = $file->getRealPath()) !== false) {
                $paths[] = $path;
            }
        }

        return $paths;
    }
}
