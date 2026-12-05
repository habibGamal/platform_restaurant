<?php

namespace App\Models\Warehouse;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Raw warehouse mirror of a POS document type that has no table of its own
 * (table wh_documents). Written only by App\Domain\Ingestion.
 */
class WhDocument extends Model
{
    use SoftDeletes;

    protected $table = 'wh_documents';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'business_date' => 'date',
            'data' => 'array',
            'ingested_at' => 'datetime',
        ];
    }
}
