<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Http\Requests\Procurement\ConfigureTenderMailRequest;
use App\Http\Requests\Procurement\ListTenderMailRecipientsRequest;
use App\Http\Requests\Procurement\SendTenderMailRequest;
use App\Http\Requests\Procurement\TenderPermissionRequest;
use App\Services\Procurement\Tenders\TenderMail;
use Illuminate\Http\JsonResponse;

class TenderMailController extends Controller
{
    public function settings(TenderPermissionRequest $request, TenderMail $mail): JsonResponse
    {
        return response()->json($mail->settings($request->user()));
    }

    public function configure(ConfigureTenderMailRequest $request, TenderMail $mail): JsonResponse
    {
        $mail->configure($request->user(), (bool) $request->validated('enabled'));

        return response()->json($mail->settings($request->user()));
    }

    public function recipients(ListTenderMailRecipientsRequest $request, int $tender, TenderMail $mail): JsonResponse
    {
        return response()->json($mail->recipients($tender))->withHeaders(['Cache-Control' => 'private, no-store']);
    }

    public function send(SendTenderMailRequest $request, int $tender, int $invitation, TenderMail $mail): JsonResponse
    {
        $status = $mail->send($request->user(), $tender, $invitation, $request->validated());

        return response()->json(['status' => $status, 'previous_link_invalidated' => true], $status === 'transport_accepted' ? 200 : 502);
    }
}
