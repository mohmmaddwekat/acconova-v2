<?php

namespace App\Services\Workspace\Conversations;

use App\Services\Workspace\WorkspaceFeaturePermissions;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Creating conversations and resolving their participants and group permissions.
 */
class ConversationSetup
{
    public function conversation(
        Request $request,
        string $conversation,
        bool $lock = false,
    ): object {
        $query =
            DB::table(
                'workspace_conversations as c',
            )
                ->join(
                    'workspace_conversation_members as me',
                    function (
                        $join,
                    ) use (
                        $request,
                    ): void {
                        $join
                            ->on(
                                'me.conversation_id',
                                '=',
                                'c.id',
                            )
                            ->where(
                                'me.user_id',
                                $request
                                    ->user()
                                    ->id,
                            );
                    },
                )
                ->where(
                    'c.organization_id',
                    $this->organizationId(),
                )
                ->where(
                    'c.id',
                    $conversation,
                )
                ->select([
                    'c.*',
                    'me.archived_at as member_archived_at',
                ]);

        if ($lock) {
            $query->lockForUpdate();
        }

        $row =
            $query->first();

        /*
         * A 404 intentionally avoids leaking the existence of private groups.
         */
        abort_unless(
            $row,
            404,
        );

        return $row;
    }

    /**
     * Return the other participant for a direct conversation.
     */
    public function directParticipant(
        object $conversation,
        int $userId,
    ): ?object {
        if (
            $conversation
                ->kind !==
            'direct'
        ) {
            return null;
        }

        return DB::table(
            'workspace_conversation_members as cm',
        )
            ->join(
                'users',
                'users.id',
                '=',
                'cm.user_id',
            )
            ->where(
                'cm.conversation_id',
                $conversation
                    ->id,
            )
            ->where(
                'cm.user_id',
                '!=',
                $userId,
            )
            ->first([
                'users.id',
                'users.name',
            ]);
    }

    /**
     * Return whether the current built-in role may create/manage groups.
     */
    public function canManageGroups(): bool
    {
        $user = request()->user();

        return $user
            && WorkspaceFeaturePermissions::allows(
                $user,
                'teamspace.groups.create',
            );
    }

    /**
     * Return the active Organization ID.
     */
    public function organizationId(): int
    {
        return app(
            TenantContext::class,
        )->id();
    }

    /**
     * Create/reuse a conversation or apply a per-user archive/restore action.
     */
    public function store(
        Request $request,
    ): JsonResponse {
        app(ConversationMessageSender::class)->touchPresence(
            $request,
        );

        /*
         * Archive/restore deliberately reuses the existing Team Space POST
         * endpoint so no extra route registration is necessary.
         */
        if (
            $request->filled(
                'action',
            )
        ) {
            return app(ConversationMessaging::class)->handleConversationAction(
                $request,
            );
        }

        $data =
            $request->validate([
                'kind' => [
                    'required',

                    Rule::in([
                        'direct',
                        'group',
                    ]),
                ],

                'name' => [
                    'nullable',
                    'string',
                    'max:100',
                ],

                'description' => [
                    'nullable',
                    'string',
                    'max:500',
                ],

                'members' => [
                    'required',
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
                        $this->organizationId(),
                    ),
                ],
            ]);

        $userId =
            (int) $request
                ->user()
                ->id;

        $members =
            array_values(
                array_unique(
                    array_map(
                        'intval',
                        $data[
                            'members'
                        ],
                    ),
                ),
            );

        if (
            $data[
                'kind'
            ] ===
            'direct'
        ) {
            if (
                count(
                    $members,
                ) !== 1
                || $members[
                    0
                ] === $userId
            ) {
                throw ValidationException::withMessages([
                    'members' => [
                        'Choose exactly one other employee.',
                    ],
                ]);
            }
        } else {
            abort_unless(
                $this->canManageGroups(),
                403,
            );

            if (
                trim(
                    (string) (
                        $data[
                            'name'
                        ]
                        ?? ''
                    ),
                ) === ''
            ) {
                throw ValidationException::withMessages([
                    'name' => [
                        'Group name is required.',
                    ],
                ]);
            }
        }

        $id =
            DB::transaction(
                function () use (
                    $data,
                    $members,
                    $userId,
                ): int {
                    $organizationId =
                        $this->organizationId();

                    if (
                        $data[
                            'kind'
                        ] ===
                        'direct'
                    ) {
                        $pair = [
                            $userId,
                            $members[
                                0
                            ],
                        ];

                        sort(
                            $pair,
                        );

                        $directKey =
                            implode(
                                ':',
                                $pair,
                            );

                        $existing =
                            DB::table(
                                'workspace_conversations',
                            )
                                ->where(
                                    'organization_id',
                                    $organizationId,
                                )
                                ->where(
                                    'direct_key',
                                    $directKey,
                                )
                                ->lockForUpdate()
                                ->first();

                        if ($existing) {
                            DB::table(
                                'workspace_conversation_members',
                            )
                                ->where(
                                    'conversation_id',
                                    $existing
                                        ->id,
                                )
                                ->where(
                                    'user_id',
                                    $userId,
                                )
                                ->update([
                                    'archived_at' => null,
                                ]);

                            return (int) $existing
                                ->id;
                        }

                        $conversationId =
                            DB::table(
                                'workspace_conversations',
                            )
                                ->insertGetId([
                                    'organization_id' => $organizationId,

                                    'created_by' => $userId,

                                    'kind' => 'direct',

                                    'direct_key' => $directKey,

                                    'name' => 'Direct message',

                                    'description' => null,

                                    'is_private' => true,

                                    'created_at' => now(),

                                    'updated_at' => now(),
                                ]);
                    } else {
                        $conversationId =
                            DB::table(
                                'workspace_conversations',
                            )
                                ->insertGetId([
                                    'organization_id' => $organizationId,

                                    'created_by' => $userId,

                                    'kind' => 'group',

                                    'direct_key' => null,

                                    'name' => trim(
                                        $data[
                                            'name'
                                        ],
                                    ),

                                    'description' => $data[
                                            'description'
                                        ]
                                        ?? null,

                                    'is_private' => true,

                                    'created_at' => now(),

                                    'updated_at' => now(),
                                ]);
                    }

                    foreach (
                        array_unique([
                            ...$members,
                            $userId,
                        ]) as $memberId
                    ) {
                        DB::table(
                            'workspace_conversation_members',
                        )->insertOrIgnore([
                            'conversation_id' => $conversationId,

                            'user_id' => $memberId,

                            'last_read_id' => 0,

                            'archived_at' => null,
                        ]);
                    }

                    return (int) $conversationId;
                },
                3,
            );

        return response()->json([
            'id' => $id,
        ], 201);
    }
}
