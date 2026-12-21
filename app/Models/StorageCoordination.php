<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class StorageCoordination extends Model
{
    protected $table = 'storage_coordination';

    public $incrementing = false;

    protected $keyType = 'int';

    protected function casts(): array
    {
        return ['baseline_ready' => 'boolean'];
    }
}
