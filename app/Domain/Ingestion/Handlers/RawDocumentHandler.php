<?php

namespace App\Domain\Ingestion\Handlers;

use App\Domain\Ingestion\Contracts\DocumentHandler;
use App\Domain\Ingestion\Contracts\HandleResult;
use App\Models\Branch;
use App\Models\Warehouse\WhDocument;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\SoftDeletingScope;

/**
 * Stores a POS document as-is in wh_documents, with the same version guard
 * as the other handlers. Used for types the reports do not read yet, so they
 * are kept instead of being rejected. Never marks a business date dirty.
 */
class RawDocumentHandler implements DocumentHandler
{
    public function __construct(private readonly string $type) {}

    public function type(): string
    {
        return $this->type;
    }

    /**
     * @param  array<string, mixed>  $document
     */
    public function handle(Branch $branch, array $document): HandleResult
    {
        $uuid = (string) $document['uuid'];
        $version = (int) $document['version'];
        $op = (string) ($document['op'] ?? 'upsert');
        $data = is_array($document['data'] ?? null) ? $document['data'] : null;

        /** @var WhDocument|null $existing */
        $existing = WhDocument::query()
            ->withoutGlobalScope(SoftDeletingScope::class)
            ->where('branch_id', $branch->id)
            ->where('doc_type', $this->type)
            ->where('uuid', $uuid)
            ->lockForUpdate()
            ->first();

        if ($existing !== null && (int) $existing->getAttribute('source_version') >= $version) {
            return HandleResult::skipped();
        }

        $now = Carbon::now();

        if ($op === 'delete') {
            if ($existing === null) {
                return HandleResult::skipped();
            }

            $existing->fill(['source_version' => $version, 'ingested_at' => $now, 'deleted_at' => $now])->save();

            return HandleResult::applied();
        }

        $businessDate = $data !== null ? ($data['business_date'] ?? $data['date'] ?? null) : null;

        $attributes = [
            'organization_id' => $branch->organization_id,
            'branch_id' => $branch->id,
            'doc_type' => $this->type,
            'uuid' => $uuid,
            'source_version' => $version,
            'business_date' => is_string($businessDate) && $businessDate !== '' ? $businessDate : null,
            'data' => $data,
            'ingested_at' => $now,
            'deleted_at' => null,
        ];

        if ($existing !== null) {
            $existing->fill($attributes)->save();

            return HandleResult::applied();
        }

        WhDocument::create($attributes);

        return HandleResult::applied(created: true);
    }
}
