<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Everything attached to one record: tags, comments, files, reminders,
 * mentionable teammates and (for parties) relationships.
 *
 * @property array<string, mixed> $resource
 */
class RecordCollaborationResource extends JsonResource
{
    /**
     * @param  array<string, mixed>  $parts
     */
    public function __construct(array $parts, private string $type, private int $recordId)
    {
        parent::__construct($parts);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'tags' => $this->resource['tags'],
            'comments' => $this->resource['comments'],
            'attachments' => $this->resource['attachments']->map(fn (object $attachment): array => [
                ...(array) $attachment,
                'preview_url' => route('record-collaboration.attachment.preview', [
                    'type' => $this->type,
                    'record' => $this->recordId,
                    'attachment' => $attachment->id,
                ]),
            ]),
            'reminders' => $this->resource['reminders'],
            'mentionables' => $this->resource['mentionables'],
            'relationships' => $this->resource['relationships'],
        ];
    }
}
