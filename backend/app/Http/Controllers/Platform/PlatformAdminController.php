<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\PlatformAdminRequest;
use App\Http\Requests\Platform\UpdateContactStatusRequest;
use App\Models\MarketingContactMessage;
use App\Queries\Platform\PlatformDashboardQuery;
use App\Services\Platform\PlatformAccess;
use App\Services\Platform\PlatformAnnouncement;
use App\Services\Platform\PlatformTeamDefaults;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class PlatformAdminController extends Controller
{
    private const SECTIONS = [
        'overview', 'organizations', 'users', 'subscriptions', 'plans',
        'website', 'seo', 'contacts', 'system', 'settings',
    ];

    public function show(PlatformAdminRequest $request, PlatformDashboardQuery $data, ?string $section = null): Response|RedirectResponse
    {
        $section = in_array($section, self::SECTIONS, true) ? $section : 'overview';

        if (! PlatformAccess::allows($request->user(), $section)) {
            $fallback = PlatformAccess::keysFor($request->user())[0] ?? null;

            abort_if($fallback === null || $section === $fallback, 403);

            return redirect()->to($fallback === 'overview' ? '/admin' : '/admin/'.$fallback);
        }

        return Inertia::render('Admin/Platform', [
            'section' => $section,
            'adminEmail' => (string) $request->user()->email,
            'overview' => $data->overview(),
            'organizations' => $section === 'organizations' ? $data->organizations() : [],
            'users' => $section === 'users' ? $data->users() : [],
            'subscriptions' => $section === 'subscriptions' ? $data->subscriptions() : [],
            'plans' => in_array($section, ['overview', 'plans'], true) ? $data->plans() : [],
            'website' => in_array($section, ['overview', 'website', 'seo'], true) ? $data->website() : [],
            'contacts' => $section === 'contacts' ? $data->contacts() : [],
            'settings' => $section === 'settings' ? [
                'announcement' => PlatformAnnouncement::settings(),
                'team_defaults' => PlatformTeamDefaults::values(),
            ] : null,
            'system' => in_array($section, ['overview', 'system', 'settings', 'seo'], true) ? $data->system() : [],
        ]);
    }

    public function updateContactStatus(UpdateContactStatusRequest $request, MarketingContactMessage $message): JsonResponse
    {
        $status = (string) $request->validated('status');
        $message->status = $status;

        if ($status === 'new') {
            $message->read_at = null;
            $message->resolved_at = null;
        } elseif ($status === 'read') {
            $message->read_at ??= now();
            $message->resolved_at = null;
        } else {
            $message->read_at ??= now();
            $message->resolved_at = now();
        }

        $message->save();

        return response()->json([
            'ok' => true,
            'data' => [
                'id' => $message->id,
                'status' => $message->status,
                'read_at' => $message->read_at?->toIso8601String(),
                'resolved_at' => $message->resolved_at?->toIso8601String(),
            ],
        ]);
    }
}
