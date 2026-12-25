<?php

namespace App\Services\Workspace\Conversations;

use App\Services\Collaboration\ConversationAdmins;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * People search and member lists for conversations.
 */
class ConversationPeople
{
    /**
     * Return Organization members available for direct messages or groups,
     * enriched with recent online-presence information.
     */
    public function people(
        Request $request,
    ): JsonResponse {
        app(ConversationMessageSender::class)->touchPresence(
            $request,
        );

        $data =
            $request->validate([
                'search' => [
                    'nullable',
                    'string',
                    'max:100',
                ],
            ]);

        $query =
            DB::table(
                'memberships',
            )
                ->join(
                    'users',
                    'users.id',
                    '=',
                    'memberships.user_id',
                )
                ->where(
                    'memberships.organization_id',
                    app(ConversationSetup::class)->organizationId(),
                )
                ->where(
                    'users.id',
                    '!=',
                    $request
                        ->user()
                        ->id,
                );

        if (
            ! empty(
                $data[
                    'search'
                ]
            )
        ) {
            $query->where(
                'users.name',
                'like',
                '%'
                .$data[
                    'search'
                ]
                .'%',
            );
        }

        $rows =
            $query
                ->orderBy(
                    'users.name',
                )
                ->limit(
                    100,
                )
                ->get([
                    'users.id',
                    'users.name',
                    'users.email',
                ]);

        $presence =
            app(ConversationInbox::class)->presenceMap(
                $rows
                    ->pluck(
                        'id',
                    )
                    ->map(
                        fn (
                            mixed $id,
                        ): int => (int) $id,
                    )
                    ->all(),
            );

        return response()->json([
            'data' => $rows
                ->map(
                    function (
                        object $person,
                    ) use (
                        $presence,
                    ): array {
                        $state =
                            $presence[
                                (int) $person
                                    ->id
                            ]
                            ?? null;

                        return [
                            'id' => (int) $person
                                ->id,

                            'name' => $person
                                ->name,

                            'email' => $person
                                ->email,

                            'is_online' => (bool) (
                                $state[
                                    'is_online'
                                ]
                                ?? false
                            ),

                            'last_seen_at' => $state[
                                    'last_seen_at'
                                ]
                                ?? null,
                        ];
                    },
                )
                ->values(),
        ]);
    }

    /**
     * Replace the member list for a managed group.
     */
    public function members(
        Request $request,
        string $conversation,
    ): JsonResponse {
        app(ConversationMessageSender::class)->touchPresence(
            $request,
        );

        $data =
            $request->validate([
                'members' => [
                    'present',
                    'array',
                    'min:1',
                    'max:100',
                ],

                'members.*' => [
                    'integer',
                    'distinct',

                    Rule::exists(
                        'memberships',
                        'user_id',
                    )->where(
                        'organization_id',
                        app(ConversationSetup::class)->organizationId(),
                    ),
                ],
            ]);

        DB::transaction(
            function () use (
                $request,
                $conversation,
                $data,
            ): void {
                $row =
                    app(ConversationSetup::class)->conversation(
                        $request,
                        $conversation,
                        true,
                    );

                abort_unless(
                    $row
                        ->kind ===
                        'group'
                    && app(ConversationAdmins::class)->contains($row, (int) $request->user()->id),
                    403,
                );

                $adminIds = app(ConversationAdmins::class)->query($row)->pluck('cm.user_id')->map(fn (mixed $id): int => (int) $id)->all();
                abort_if(array_diff($adminIds, [...array_map('intval', $data['members']), (int) $row->created_by]) !== [], 422, 'Remove the admin role before removing an administrator from the group.');

                $ids =
                    array_values(
                        array_unique([
                            ...array_map(
                                'intval',
                                $data[
                                    'members'
                                ],
                            ),

                            (int) $row
                                ->created_by,
                        ]),
                    );

                DB::table(
                    'workspace_conversation_members',
                )
                    ->where(
                        'conversation_id',
                        $row
                            ->id,
                    )
                    ->whereNotIn(
                        'user_id',
                        $ids,
                    )
                    ->delete();

                foreach (
                    $ids as $id
                ) {
                    DB::table(
                        'workspace_conversation_members',
                    )->insertOrIgnore([
                        'conversation_id' => $row
                            ->id,

                        'user_id' => $id,

                        'last_read_id' => 0,

                        'archived_at' => null,
                    ]);
                }
            },
            3,
        );

        return response()->json([
            'saved' => true,
        ]);
    }
}
