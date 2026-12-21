<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        $app = parent::createApplication();
        $connection = $app['config']->get('database.default');
        $database = $app['config']->get("database.connections.{$connection}.database");

        if ($connection !== 'sqlite' || $database !== ':memory:') {
            throw new RuntimeException('Tests must use the isolated in-memory SQLite database.');
        }

        $databaseConnection = $app['db']->connection();

        if ($databaseConnection->getDriverName() !== 'sqlite'
            || $databaseConnection->getDatabaseName() !== ':memory:') {
            throw new RuntimeException('The active test database connection is not in-memory SQLite.');
        }

        return $app;
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }

    protected function fakeTrustedPrivateDisk(string $disk): void
    {
        $fakeDisk = Storage::fake($disk);
        config(["filesystems.disks.{$disk}.root" => $fakeDisk->path('')]);

        $marker = config("filesystems.disks.{$disk}.health_marker");
        $value = config("filesystems.disks.{$disk}.health_marker_value");

        if (! is_string($marker) || $marker === '' || ! is_string($value) || $value === '') {
            throw new RuntimeException("Private test disk [{$disk}] has no configured health marker.");
        }

        Storage::disk($disk)->put($marker, $value);
    }
}
