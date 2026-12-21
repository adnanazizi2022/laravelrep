<?php

namespace App\Http\Requests;

use App\Enums\IdentityDocumentType;
use App\Models\IdentityVerificationRequest as IdentityVerificationRecord;
use App\Support\IdentityDocumentFile;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

class StoreIdentityVerificationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null
            && Gate::forUser($this->user())->allows('create', IdentityVerificationRecord::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'documents' => ['required', 'array', 'min:1', 'max:4'],
            'documents.*' => ['required', 'array:type,file'],
            'documents.*.type' => ['required', Rule::enum(IdentityDocumentType::class)],
            'documents.*.file' => [
                'required',
                'file',
                'mimes:jpg,jpeg,png,pdf',
                'mimetypes:image/jpeg,image/png,application/pdf',
                'max:5120',
            ],
            'user_id' => ['prohibited'],
            'verification_request_id' => ['prohibited'],
            'status' => ['prohibited'],
            'decision' => ['prohibited'],
            'admin_user_id' => ['prohibited'],
            'storage_path' => ['prohibited'],
            'mime_type' => ['prohibited'],
            'size_bytes' => ['prohibited'],
            'ai' => ['prohibited'],
            'ai_analysis' => ['prohibited'],
            'analysis' => ['prohibited'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            for ($index = 0; $index < 4; $index++) {
                $file = $this->file("documents.{$index}.file");

                if (! $file instanceof UploadedFile || ! $file->isValid()) {
                    continue;
                }

                if (IdentityDocumentFile::inspect($file) === null) {
                    $validator->errors()->add(
                        "documents.{$index}.file",
                        __('validation.identity_verification.invalid_document'),
                    );
                }
            }
        });
    }

    /**
     * @return list<array{type: string, file: UploadedFile}>
     */
    public function documentData(): array
    {
        $documents = $this->validated()['documents'] ?? [];
        $result = [];

        foreach ($documents as $document) {
            $type = $document['type'] ?? null;
            $file = $document['file'] ?? null;

            if (! is_string($type) || ! $file instanceof UploadedFile) {
                throw ValidationException::withMessages([
                    'documents' => [__('validation.identity_verification.invalid_document')],
                ]);
            }

            $result[] = ['type' => $type, 'file' => $file];
        }

        return $result;
    }
}
