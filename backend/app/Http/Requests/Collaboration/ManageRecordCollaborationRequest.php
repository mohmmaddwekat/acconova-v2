<?php

namespace App\Http\Requests\Collaboration;

/**
 * Authorizes changes (write access) to the target record.
 */
class ManageRecordCollaborationRequest extends RecordCollaborationRequest
{
    protected function writesRecord(): bool
    {
        return true;
    }
}
