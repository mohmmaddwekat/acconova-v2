<?php

namespace App\Http\Controllers\Marketing;

use App\Actions\Marketing\StoreContactMessage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Marketing\ContactMessageRequest;
use Illuminate\Http\RedirectResponse;

final class MarketingContactController extends Controller
{
    public function __invoke(ContactMessageRequest $request, StoreContactMessage $messages): RedirectResponse
    {
        if ($request->isSpam()) {
            return back()->with('contact_success', $this->text('شكرًا — تم استلام رسالتك.', 'Thanks — your message has been received.'));
        }

        $messages->execute($request->validated());

        return back()->with('contact_success', $this->text('شكرًا — تم حفظ رسالتك وسيتابعها فريق AccoNova.', 'Thanks — your message has been saved and the AccoNova team can follow up.'));
    }

    private function text(string $arabic, string $english): string
    {
        return app()->getLocale() === 'ar' ? $arabic : $english;
    }
}
