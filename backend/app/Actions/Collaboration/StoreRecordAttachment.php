<?php

namespace App\Actions\Collaboration;

use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class StoreRecordAttachment
{
    public function __construct(private TenantContext $tenant) {}

    /**
     * @return int the new attachment id
     */
    public function execute(User $uploader, string $type, Model $record, UploadedFile $file): int
    {
        $organizationId = $this->tenant->id();
        $path = $file->store(
            'collaboration/'.$organizationId.'/'.$type.'/'.$record->getKey(),
            'local',
        );

        return DB::table('record_attachments')->insertGetId([
            'organization_id' => $organizationId,
            'record_type' => $type,
            'record_id' => $record->getKey(),
            'uploaded_by' => $uploader->id,
            'disk' => 'local',
            'path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType(),
            'size_bytes' => $file->getSize(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
