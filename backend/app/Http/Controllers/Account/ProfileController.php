<?php

namespace App\Http\Controllers\Account;

use App\Actions\Account\UpdateProfile;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\UpdateProfilePrivacyRequest;
use App\Http\Requests\Account\UpdateProfileRequest;
use App\Http\Resources\ProfileResource;
use App\Services\Account\ProfileEmployment;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    /**
     * Return the authenticated account together with its current-workspace
     * employment identity.
     */
    public function show(Request $request, ProfileEmployment $employment): ProfileResource
    {
        return new ProfileResource($employment->profileFor($request));
    }

    /**
     * Update account-owned profile fields.
     */
    public function update(UpdateProfileRequest $request, UpdateProfile $action, ProfileEmployment $employment): ProfileResource
    {
        $action->execute($request->user(), $request->validated());

        return new ProfileResource($employment->profileFor($request));
    }

    /**
     * Choose whether workspace colleagues can see the e-mail and phone.
     */
    public function privacy(UpdateProfilePrivacyRequest $request, UpdateProfile $action, ProfileEmployment $employment): ProfileResource
    {
        $action->execute($request->user(), $request->validated());

        return new ProfileResource($employment->profileFor($request));
    }
}
