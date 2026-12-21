<?php

namespace Tests\Unit;

use App\Models\IdentityVerificationDocument;
use App\Services\IdentityOcrClient;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;
use UnexpectedValueException;

class IdentityOcrClientTest extends TestCase
{
    public function test_it_sends_private_documents_to_the_loopback_service_with_a_bearer_token(): void
    {
        Config::set('services.identity_ocr.url', 'http://127.0.0.1:8090');
        Config::set('services.identity_ocr.token', 'test-token-that-is-not-a-secret');
        Storage::fake('identity_documents');
        Storage::disk('identity_documents')->put('document.jpg', "\xFF\xD8\xFFdocument");
        Http::fake([
            '127.0.0.1:8090/v1/analyze' => Http::response([
                'text' => 'Readable text',
                'page_count' => 1,
                'mean_confidence' => 81.5,
                'warnings' => [],
            ]),
        ]);

        $result = app(IdentityOcrClient::class)->analyze($this->document());

        $this->assertSame('Readable text', $result['text']);
        Http::assertSent(fn (ClientRequest $request): bool => $request->hasHeader(
            'Authorization',
            'Bearer test-token-that-is-not-a-secret',
        ) && $request->url() === 'http://127.0.0.1:8090/v1/analyze');
    }

    public function test_it_rejects_non_loopback_destinations_before_sending_credentials(): void
    {
        Config::set('services.identity_ocr.url', 'https://ocr.example.test');
        Config::set('services.identity_ocr.token', 'test-token-that-is-not-a-secret');
        Http::fake();

        try {
            app(IdentityOcrClient::class)->analyze($this->document());
            $this->fail('The OCR client must reject remote destinations.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Identity OCR must use a loopback HTTP address.', $exception->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_it_rejects_invalid_service_payloads(): void
    {
        Config::set('services.identity_ocr.url', 'http://127.0.0.1:8090');
        Config::set('services.identity_ocr.token', 'test-token-that-is-not-a-secret');
        Storage::fake('identity_documents');
        Storage::disk('identity_documents')->put('document.jpg', "\xFF\xD8\xFFdocument");
        Http::fake([
            '127.0.0.1:8090/v1/analyze' => Http::response([
                'text' => 'OCR must not decide',
                'page_count' => 1,
                'decision' => 'approved',
            ]),
        ]);

        $this->expectException(UnexpectedValueException::class);

        app(IdentityOcrClient::class)->analyze($this->document());
    }

    public function test_it_rejects_oversized_stored_documents(): void
    {
        Config::set('services.identity_ocr.url', 'http://127.0.0.1:8090');
        Config::set('services.identity_ocr.token', 'test-token-that-is-not-a-secret');
        Storage::fake('identity_documents');
        Storage::disk('identity_documents')->put('document.jpg', str_repeat('x', 5 * 1024 * 1024 + 1));
        Http::fake();

        $this->expectException(RuntimeException::class);

        app(IdentityOcrClient::class)->analyze($this->document());
    }

    private function document(): IdentityVerificationDocument
    {
        $document = new IdentityVerificationDocument;
        $document->storage_path = 'document.jpg';
        $document->mime_type = 'image/jpeg';

        return $document;
    }
}
