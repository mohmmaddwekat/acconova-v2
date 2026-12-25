<?php

namespace App\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Http\Requests\Workspace\ConversationLibraryRequest;
use App\Http\Requests\Workspace\ConversationRequest;
use App\Http\Requests\Workspace\UpdateConversationSettingsRequest;
use App\Services\Workspace\Conversations\ConversationSettings;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WorkspaceConversationSettingsController extends Controller
{
    public function __construct(private readonly ConversationSettings $settings) {}

    public function show(ConversationRequest $request, string $conversation): JsonResponse
    {
        return $this->settings->show($request, $conversation);
    }

    public function library(ConversationLibraryRequest $request, string $conversation): JsonResponse
    {
        return $this->settings->library($request, $conversation);
    }

    public function avatar(ConversationRequest $request, string $conversation): StreamedResponse
    {
        return $this->settings->avatar($request, $conversation);
    }

    public function update(UpdateConversationSettingsRequest $request, string $conversation): JsonResponse
    {
        return $this->settings->update($request, $conversation);
    }
}
