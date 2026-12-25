<?php

namespace App\Http\Requests\Collaboration;

class UploadRecordAttachmentRequest extends RecordCollaborationRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'file' => [
                'required',
                'file',
                'max:10240',
                'mimes:pdf,png,jpg,jpeg,webp,doc,docx,xls,xlsx,csv,txt',
            ],
        ];
    }
}
