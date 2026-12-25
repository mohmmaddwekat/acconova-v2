<?php

namespace App\Http\Controllers\Account;

use App\Actions\Account\SaveProfilePreferences;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\PreferencesProfileCenterRequest;
use App\Http\Resources\ProfilePreferenceResource;
use App\Queries\Account\ProfilePreferenceQuery;
use Illuminate\Http\Request;

class ProfilePreferenceController extends Controller
{
    public function show(Request $request, ProfilePreferenceQuery $query): ProfilePreferenceResource
    {
        return new ProfilePreferenceResource($query->execute($request->user()));
    }

    public function update(PreferencesProfileCenterRequest $request, SaveProfilePreferences $action): ProfilePreferenceResource
    {
        return new ProfilePreferenceResource($action->execute($request->user(), $request->validated()));
    }
}
