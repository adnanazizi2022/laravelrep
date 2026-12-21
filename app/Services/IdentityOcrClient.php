<?php

namespace App\Services;

use App\Models\IdentityVerificationDocument;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use UnexpectedValueException;

class IdentityOcrClient
{
    /**
     * @return array{text: string, page_count: int, mean_confidence: float|null, warnings: list<string>}
     */
    public function analyze(IdentityVerificationDocument $document): array
    {
        $url = config('services.identity_ocr.url');
        $token = config('services.identity_ocr.token');

        if (! is_string($url) || $url === '' || ! is_string($token) || trim($token) === '') {
            throw new RuntimeException('Identity OCR is not configured.');
        }

        $urlParts = parse_url($url);

        if (! is_array($urlParts)
            || ($urlParts['scheme'] ?? null) !== 'http'
            || ! in_array($urlParts['host'] ?? null, ['127.0.0.1', '[::1]', '::1'], true)
            || isset($urlParts['user'])
            || isset($urlParts['pass'])) {
            throw new RuntimeException('Identity OCR must use a loopback HTTP address.');
        }

        $contents = Storage::disk('identity_documents')->get($document->storage_path);

        if (! is_string($contents) || strlen($contents) > 5 * 1024 * 1024) {
            throw new RuntimeException('The stored identity document is unavailable.');
        }

        $extension = match ($document->mime_type) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'application/pdf' => 'pdf',
            default => throw new RuntimeException('The stored identity document type is unsupported.'),
        };

        $response = Http::acceptJson()
            ->withToken($token)
            ->connectTimeout(3)
            ->timeout(45)
            ->withOptions(['allow_redirects' => false])
            ->attach('file', $contents, 'document.'.$extension)
            ->post(rtrim($url, '/').'/v1/analyze');
        $response->throw();

        $payload = $response->json();
        $allowedFields = ['text', 'page_count', 'mean_confidence', 'warnings'];

        if (! is_array($payload)
            || array_diff(array_keys($payload), $allowedFields) !== []
            || ! is_string($payload['text'] ?? null)
            || strlen($payload['text']) > 200_000
            || ! is_int($payload['page_count'] ?? null)
            || $payload['page_count'] < 1
            || $payload['page_count'] > 5) {
            throw new UnexpectedValueException('The identity OCR service returned an invalid response.');
        }

        $confidence = $payload['mean_confidence'] ?? null;

        if ($confidence !== null && (! is_numeric($confidence) || $confidence < 0 || $confidence > 100)) {
            throw new UnexpectedValueException('The identity OCR service returned an invalid response.');
        }

        $warnings = $payload['warnings'] ?? [];

        if (! is_array($warnings) || count($warnings) > 20) {
            throw new UnexpectedValueException('The identity OCR service returned an invalid response.');
        }

        return [
            'text' => $payload['text'],
            'page_count' => $payload['page_count'],
            'mean_confidence' => $confidence === null ? null : (float) $confidence,
            'warnings' => array_values(array_filter($warnings, 'is_string')),
        ];
    }
}
