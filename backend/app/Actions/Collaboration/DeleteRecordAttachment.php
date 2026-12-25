<?php

namespace App\Actions\Collaboration;

use App\Queries\Collaboration\RecordCollaborationQuery;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class DeleteRecordAttachment
{
    public function __construct(private RecordCollaborationQuery $attachments) {}

    /**
     * Remove the stored file and its record; 404 when it is not the record's.
     */
    public function execute(string $type, Model $record, int $attachmentId): void
    {
        $row = $this->attachments->attachment($type, (int) $record->getKey(), $attachmentId);

        abort_unless($row, 404);

        Storage::disk($row->disk)->delete($row->path);

        DB::table('record_attachments')->where('id', $row->id)->delete();
    }
}
