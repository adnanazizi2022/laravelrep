<?php

namespace Tests\Unit;

use App\Services\StorageInventoryService;
use RuntimeException;
use Tests\TestCase;

class StorageInventoryTrustedRootTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'nikah-connect-storage-root-'.bin2hex(random_bytes(8));
        mkdir($this->root, 0700, true);

        config(['filesystems.disks.trusted_root_test' => [
            'driver' => 'local',
            'root' => $this->root,
            'health_marker' => '.trusted-root-health',
            'health_marker_value' => 'trusted-root-test-v1',
        ]]);
    }

    protected function tearDown(): void
    {
        $marker = $this->root.DIRECTORY_SEPARATOR.'.trusted-root-health';
        if (is_file($marker)) {
            unlink($marker);
        }

        if (is_dir($this->root)) {
            rmdir($this->root);
        }

        parent::tearDown();
    }

    public function test_local_directory_with_matching_health_marker_is_trusted(): void
    {
        file_put_contents($this->root.DIRECTORY_SEPARATOR.'.trusted-root-health', 'trusted-root-test-v1');

        app(StorageInventoryService::class)->assertStorageHealthy('trusted_root_test');
        $this->addToAssertionCount(1);
    }

    public function test_local_directory_without_health_marker_is_rejected(): void
    {
        try {
            app(StorageInventoryService::class)->assertStorageHealthy('trusted_root_test');
            $this->fail('A private storage root without its health marker must be rejected.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Private storage is unavailable or untrusted.', $exception->getMessage());
        }
    }
}
