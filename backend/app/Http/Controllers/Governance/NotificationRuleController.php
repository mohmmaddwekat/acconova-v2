<?php

namespace App\Http\Controllers\Governance;

use App\Actions\Governance\DeleteNotificationRule;
use App\Actions\Governance\SaveNotificationRule;
use App\Http\Controllers\Controller;
use App\Http\Requests\Governance\OwnedNotificationRuleRequest;
use App\Http\Requests\Governance\SaveNotificationRuleRequest;
use App\Queries\Governance\NotificationRuleQuery;
use App\Services\Governance\NotificationRuleOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * A user's own rules for when to be notified.
 */
class NotificationRuleController extends Controller
{
    public function index(Request $request, NotificationRuleQuery $rules): JsonResponse
    {
        return response()->json([
            'data' => $rules->forUser($request->user()),
            'meta' => [
                'categories' => NotificationRuleOptions::CATEGORIES,
                'kinds' => NotificationRuleOptions::KINDS,
                'fields' => NotificationRuleOptions::FIELDS,
            ],
        ]);
    }

    public function store(SaveNotificationRuleRequest $request, SaveNotificationRule $action): JsonResponse
    {
        return response()->json(['data' => $action->execute($request->user(), $request->payload(), null)], 201);
    }

    public function update(SaveNotificationRuleRequest $request, string $rule, SaveNotificationRule $action): JsonResponse
    {
        return response()->json(['data' => $action->execute($request->user(), $request->payload(), $request->rule())]);
    }

    public function destroy(OwnedNotificationRuleRequest $request, string $rule, DeleteNotificationRule $action): JsonResponse
    {
        $action->execute($request->rule());

        return response()->json(['ok' => true]);
    }
}
