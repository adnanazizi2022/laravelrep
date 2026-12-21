<?php

namespace App\Models;

use App\Enums\IdentityDocumentType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $verification_request_id
 * @property IdentityDocumentType $document_type
 * @property string $storage_path
 * @property string $mime_type
 * @property int $size_bytes
 * @property IdentityVerificationAnalysis|null $analysis
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([])]
#[Hidden(['storage_path'])]
class IdentityVerificationDocument extends Model
{
    protected function casts(): array
    {
        return [
            'document_type' => IdentityDocumentType::class,
            'size_bytes' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<IdentityVerificationRequest, $this>
     */
    public function verificationRequest(): BelongsTo
    {
        return $this->belongsTo(IdentityVerificationRequest::class, 'verification_request_id');
    }

    /**
     * @return HasOne<IdentityVerificationAnalysis, $this>
     */
    public function analysis(): HasOne
    {
        return $this->hasOne(IdentityVerificationAnalysis::class, 'verification_document_id');
    }
}
