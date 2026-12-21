<?php

namespace App\Services;

final class OrphanFileReconciliationService
{
    public function __construct(private readonly StorageInventoryService $inventory) {}

    /** @return array<string, array{status:string, scanned:int, queued:int, referenced:int, existing:int, recent:int}> */
    public function reconcile(): array
    {
        return $this->inventory->reconcile();
    }
}
