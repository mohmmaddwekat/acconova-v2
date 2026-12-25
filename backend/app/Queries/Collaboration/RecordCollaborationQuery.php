<?php

namespace App\Queries\Collaboration;

use App\Models\Membership;
use App\Models\Party;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reads the tags, comments, files and reminders attached to a record.
 */
class RecordCollaborationQuery
{
    public function __construct(private TenantContext $tenant) {}

    /**
     * @return Collection<int, object>
     */
    public function tags(string $type, int $recordId): Collection
    {
        return DB::table('record_taggables as rt')
            ->join('record_tags as t', 't.id', '=', 'rt.record_tag_id')
            ->where('rt.organization_id', $this->tenant->id())
            ->where('rt.record_type', $type)
            ->where('rt.record_id', $recordId)
            ->orderBy('t.name')
            ->get(['t.id', 't.name', 't.slug', 't.color']);
    }

    /**
     * @return Collection<int, object>
     */
    public function comments(string $type, int $recordId): Collection
    {
        return DB::table('record_comments as c')
            ->join('users as u', 'u.id', '=', 'c.user_id')
            ->where('c.organization_id', $this->tenant->id())
            ->where('c.record_type', $type)
            ->where('c.record_id', $recordId)
            ->latest('c.id')
            ->limit(100)
            ->get(['c.id', 'c.body', 'c.user_id', 'u.name as user_name', 'c.edited_at', 'c.created_at']);
    }

    /**
     * @return Collection<int, object>
     */
    public function attachments(string $type, int $recordId): Collection
    {
        return DB::table('record_attachments as a')
            ->join('users as u', 'u.id', '=', 'a.uploaded_by')
            ->where('a.organization_id', $this->tenant->id())
            ->where('a.record_type', $type)
            ->where('a.record_id', $recordId)
            ->latest('a.id')
            ->get([
                'a.id',
                'a.original_name',
                'a.mime_type',
                'a.size_bytes',
                'a.uploaded_by',
                'u.name as uploaded_by_name',
                'a.created_at',
            ]);
    }

    public function attachment(string $type, int $recordId, int $attachmentId): ?object
    {
        return DB::table('record_attachments')
            ->where('organization_id', $this->tenant->id())
            ->where('record_type', $type)
            ->where('record_id', $recordId)
            ->where('id', $attachmentId)
            ->first();
    }

    /**
     * The viewer's own open reminders on the record.
     *
     * @return Collection<int, object>
     */
    public function reminders(string $type, int $recordId, int $userId): Collection
    {
        return DB::table('record_reminders')
            ->where('organization_id', $this->tenant->id())
            ->where('record_type', $type)
            ->where('record_id', $recordId)
            ->where('user_id', $userId)
            ->whereNull('completed_at')
            ->orderBy('due_at')
            ->get(['id', 'note', 'due_at', 'notified_at', 'completed_at']);
    }

    /**
     * Workspace members who can be @mentioned.
     *
     * @return Collection<int, array{id: int, name: string, email: string}>
     */
    public function mentionables(): Collection
    {
        return Membership::query()
            ->with('user:id,name,email')
            ->get()
            ->pluck('user')
            ->filter()
            ->unique('id')
            ->values()
            ->map(fn ($user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
            ]);
    }

    /**
     * Parties of the opposite kind that the party can be linked to.
     *
     * @return EloquentCollection<int, Party>
     */
    public function relationshipCandidates(Party $party, string $search): EloquentCollection
    {
        $query = Party::query()
            ->where('type', $party->type->value === 'company' ? 'person' : 'company')
            ->orderByRaw("COALESCE(NULLIF(company_name, ''), NULLIF(name, ''), '')");

        if ($search !== '') {
            $query->where(function ($inner) use ($search): void {
                $inner
                    ->where('name', 'like', '%'.$search.'%')
                    ->orWhere('company_name', 'like', '%'.$search.'%')
                    ->orWhere('email', 'like', '%'.$search.'%');
            });
        }

        return $query->limit(25)->get(['id', 'type', 'name', 'company_name', 'email']);
    }
}
