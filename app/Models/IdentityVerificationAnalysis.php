<?php

namespace App\Models;

use App\Enums\IdentityVerificationAnalysisStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $verification_document_id
 * @property IdentityVerificationAnalysisStatus $status
 * @property array{text: string, page_count: int, mean_confidence: float|null, warnings: list<string>}|null $result
 * @property string|null $failure_code
 * @property int $attempts
 * @property CarbonImmutable|null $analyzed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([])]
#[Hidden(['result'])]
class IdentityVerificationAnalysis extends Model
{
    protected function casts(): array
    {
        return [
            'status' => IdentityVerificationAnalysisStatus::class,
            'result' => 'encrypted:array',
            'attempts' => 'integer',
            'analyzed_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<IdentityVerificationDocument, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(IdentityVerificationDocument::class, 'verification_document_id');
    }
}
