<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\PlatformSetting;
use App\Services\Platform\PlatformAnnouncement;
use App\Services\Platform\PlatformAudit;
use App\Services\Platform\PlatformTeamDefaults;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class PlatformSettingsController extends Controller
{
    public function announcement(Request $request): JsonResponse
    {
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'message_ar' => ['nullable', 'string', 'max:300'],
            'message_en' => ['nullable', 'string', 'max:300'],
            'level' => ['required', Rule::in(PlatformAnnouncement::LEVELS)],
            'expires_at' => ['nullable', 'date', 'after:now'],
        ]);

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

    public function teamDefaults(Request $request): JsonResponse
    {
        $data = $request->validate([
            'commission_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'commission_months' => ['nullable', 'integer', 'min:1', 'max:120'],
            'currency' => ['required', 'string', 'size:3'],
        ]);

        PlatformSetting::write([
            'team.commission_rate' => $data['commission_rate'],
            'team.commission_months' => $data['commission_months'] ?? null,
            'team.currency' => strtoupper($data['currency']),
        ]);

        PlatformAudit::record('team_defaults.updated');

        return response()->json(['ok' => true, 'defaults' => PlatformTeamDefaults::values()]);
    }
}
