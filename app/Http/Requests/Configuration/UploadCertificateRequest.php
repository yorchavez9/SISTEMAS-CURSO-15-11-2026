<?php

namespace App\Http\Requests\Configuration;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

class UploadCertificateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('settings.company.manage') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // .pfx/.p12 no tienen un MIME fiable: se valida la extensión.
            'certificate' => ['required', 'file', 'max:1024', 'extensions:pfx,p12'],
            'password' => ['required', 'string', 'max:255'],
            'valid_until' => ['nullable', 'date', 'after:today'],
        ];
    }

    public function certificate(): UploadedFile
    {
        /** @var UploadedFile */
        return $this->file('certificate');
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['certificate' => 'certificado', 'password' => 'contraseña del certificado', 'valid_until' => 'fecha de vencimiento'];
    }
}
