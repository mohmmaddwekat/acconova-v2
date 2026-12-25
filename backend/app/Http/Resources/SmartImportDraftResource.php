<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SmartImportDraftResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $summary = (array) $this->commit_summary;

        return [
            'id' => $this->id,
            'file_name' => $this->source_file_name,
            'target_entity' => $this->target_entity,
            'status' => $this->status,
            'rows' => count((array) $this->extracted_rows),
            'processed' => $this->processed,
            'summary' => array_intersect_key($summary, array_flip(['created', 'updated', 'skipped', 'total'])),
            'rollback' => $summary['rollback'] ?? null,
        ];
    }
}
