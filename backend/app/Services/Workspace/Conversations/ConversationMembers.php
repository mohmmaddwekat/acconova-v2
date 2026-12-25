<?php

namespace App\Services\Workspace\Conversations;

use App\Services\Collaboration\ConversationAdmins;
use App\Services\Collaboration\MessageRestrictions;
use App\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * One member's profile card inside a conversation, and what an admin may do to them: mute, block, promote.
 */
class ConversationMembers
{
    public function __construct(private readonly ConversationAdmins $admins) {}

    /**
     * The conversation row, provided both the caller and the member belong to it and to the workspace; 404 otherwise.
     */
    public function resolve(int $callerId, string $conversation, string $member): object
    {
        $row = DB::table('workspace_conversations')->where('organization_id', app(TenantContext::class)->id())->where('id', $conversation)->first();
        abort_unless($row, 404);
        foreach ([$callerId, (int) $member] as $userId) {
            abort_unless(DB::table('workspace_conversation_members')->where('conversation_id', $row->id)->where('user_id', $userId)->exists(), 404);
            abort_unless(DB::table('memberships')->where('organization_id', $row->organization_id)->where('user_id', $userId)->exists(), 404);
        }

        return $row;
    }

    /**
     * @return array<string, mixed>
     */
    public function profile(object $row, int $callerId, string $member): array
    {
        $user = DB::table('users')->where('id', $member)->first(['id', 'name', 'job_title', 'bio', 'avatar_path']);
        $active = app(MessageRestrictions::class)->active((int) $row->organization_id)->where('user_id', $member);
        $direct = (clone $active)->where('scope', 'direct')->where('context_id', $callerId)->first();
        $group = $row->kind === 'group' ? (clone $active)->where('scope', 'group')->where('context_id', $row->id)->first() : null;
        $serialize = static fn (?object $item): ?array => $item ? ['expires_at' => $item->expires_at ? Carbon::parse($item->expires_at)->toIso8601String() : null] : null;
        $canManage = $this->admins->contains($row, $callerId);
        $targetIsAdmin = $this->admins->contains($row, (int) $member);

        return [
            'id' => (int) $user->id,
            'name' => $user->name,
            'job_title' => $user->job_title,
            'bio' => $user->bio,
            'avatar_url' => $user->avatar_path ? route('team-space.member-avatar', ['conversation' => $row->id, 'member' => $member]) : null,
            'is_admin' => $targetIsAdmin,
            'can_change_admin' => $canManage && (int) $member !== (int) $row->created_by && (int) $member !== $callerId,
            'can_mute_group' => $canManage && ! $targetIsAdmin && (int) $member !== $callerId,
            'direct_block' => $serialize($direct),
            'group_mute' => $serialize($group),
        ];
    }

    public function avatar(string $member): StreamedResponse
    {
        $path = DB::table('users')->where('id', $member)->value('avatar_path');
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, ['Cache-Control' => 'private, max-age=300', 'X-Content-Type-Options' => 'nosniff']);
    }

    /**
     * Mute a member in a group (admins only) or block them in a direct chat, optionally until a time.
     *
     * @param  array{scope: string, enabled: bool, expires_at?: string|null}  $data
     */
    public function restrict(object $row, int $callerId, string $member, array $data): void
    {
        if ($data['scope'] === 'group') {
            abort_unless($this->admins->contains($row, $callerId), 403);
            abort_if($this->admins->contains($row, (int) $member), 422, 'Remove the admin role before muting this member.');
        }

        $key = [
            'organization_id' => $row->organization_id,
            'scope' => $data['scope'],
            'context_id' => $data['scope'] === 'group' ? $row->id : $callerId,
            'user_id' => (int) $member,
        ];

        if ($data['enabled']) {
            DB::table('workspace_message_restrictions')->upsert([$key + [
                'muted_by' => $callerId,
                'expires_at' => isset($data['expires_at']) ? Carbon::parse($data['expires_at'])->utc()->format('Y-m-d H:i:s') : null,
                'created_at' => now(),
                'updated_at' => now(),
            ]], array_keys($key), ['muted_by', 'expires_at', 'updated_at']);
        } else {
            DB::table('workspace_message_restrictions')->where($key)->delete();
        }
    }

    /**
     * Promote a member to group admin or take the role away; promoting also lifts any group mute.
     */
    public function setAdmin(int $callerId, string $conversation, string $member, bool $isAdmin): void
    {
        DB::transaction(function () use ($callerId, $conversation, $member, $isAdmin): void {
            $row = DB::table('workspace_conversations')->where('organization_id', app(TenantContext::class)->id())->where('id', $conversation)->lockForUpdate()->first();
            abort_unless($row && $this->admins->contains($row, $callerId), 403);
            abort_if((int) $member === (int) $row->created_by || (int) $member === $callerId, 422, 'The group creator and your own role cannot be changed here.');
            $target = DB::table('workspace_conversation_members')->where('conversation_id', $conversation)->where('user_id', $member);
            abort_unless((clone $target)->exists(), 404);
            $target->update(['is_admin' => $isAdmin]);
            if ($isAdmin) {
                DB::table('workspace_message_restrictions')->where('organization_id', $row->organization_id)->where('scope', 'group')->where('context_id', $row->id)->where('user_id', $member)->delete();
            }
        });
    }
}
