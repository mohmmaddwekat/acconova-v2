<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\AnnouncementPlatformSettingsRequest;
use App\Http\Requests\Platform\TeamDefaultsPlatformSettingsRequest;
use App\Models\PlatformSetting;
use App\Services\Platform\PlatformAnnouncement;
use App\Services\Platform\PlatformAudit;
use App\Services\Platform\PlatformTeamDefaults;
use Illuminate\Http\JsonResponse;

final class PlatformSettingsController extends Controller
{
    public function announcement(AnnouncementPlatformSettingsRequest $request): JsonResponse
    {
        $data = $request->validated();

        abort_if(
            $data['enabled'] && blank($data['message_ar'] ?? null) && blank($data['message_en'] ?? null),
            422,
            'An active announcement needs a message.',
        );

        PlatformSetting::write([
            'announcement.enabled' => (bool) $data['enabled'],
            'announcement.message_ar' => $data['message_ar'] ?? '',
            'announcement.message_en' => $data['message_en'] ?? '',
            'announcement.level' => $data['level'],
            'announcement.expires_at' => $data['expires_at'] ?? null,
        ]);

        PlatformAudit::record($data['enabled'] ? 'announcement.published' : 'announcement.disabled', $data['level']);

        return response()->json(['ok' => true, 'announcement' => PlatformAnnouncement::settings()]);
    }

    public function teamDefaults(TeamDefaultsPlatformSettingsRequest $request): JsonResponse
    {
        $data = $request->validated();

        PlatformSetting::write([
            'team.commission_rate' => $data['commission_rate'],
            'team.commission_months' => $data['commission_months'] ?? null,
            'team.currency' => strtoupper($data['currency']),
        ]);

        PlatformAudit::record('team_defaults.updated');

        return response()->json(['ok' => true, 'defaults' => PlatformTeamDefaults::values()]);
    }
}
