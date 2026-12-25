<?php

namespace App\Http\Requests\Staff;

use App\Services\Staff\StaffInvitations;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Only the person the invitation was sent to may accept it.
 */
class AcceptStaffInvitationRequest extends FormRequest
{
    private ?object $invite = null;

    public function authorize(): bool
    {
        $this->invite = app(StaffInvitations::class)->lookup((string) $this->route('token'));
        abort_unless(strtolower($this->user()->email) === $this->invite->email, 403);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    public function invite(): object
    {
        return $this->invite;
    }
}
