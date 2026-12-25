<?php

namespace App\Http\Requests\Collaboration;

use App\Models\Party;
use App\Services\Collaboration\CollaborationRecordResolver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Resolves and authorizes the record a collaboration action targets before
 * any input is validated. Read access by default; see
 * ManageRecordCollaborationRequest for write access.
 */
class RecordCollaborationRequest extends FormRequest
{
    private ?Model $record = null;

    public function authorize(): bool
    {
        $this->record = app(CollaborationRecordResolver::class)->resolveRecord(
            $this,
            $this->recordType(),
            (int) $this->route('record'),
            $this->writesRecord(),
        );

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    public function recordType(): string
    {
        return (string) ($this->route('type') ?? 'party');
    }

    public function record(): Model
    {
        return $this->record ?? throw new \LogicException('The record has not been authorized yet.');
    }

    public function party(): Party
    {
        $record = $this->record();
        abort_unless($record instanceof Party, 404);

        return $record;
    }

    protected function writesRecord(): bool
    {
        return false;
    }
}
