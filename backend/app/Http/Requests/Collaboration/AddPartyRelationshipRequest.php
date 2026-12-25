<?php

namespace App\Http\Requests\Collaboration;

class AddPartyRelationshipRequest extends ManageRecordCollaborationRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'other_party_id' => ['required', 'integer'],
            'title' => ['nullable', 'string', 'max:120'],
            'department' => ['nullable', 'string', 'max:120'],
            'is_primary' => ['sometimes', 'boolean'],
        ];
    }
}
