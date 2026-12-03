<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Notifications\ConfirmAccountDeletion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $data = $request->safe()->except('image');

        $user = $request->user();
        $user->fill($data);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        if ($request->hasFile('image')) {
            $user->addMediaFromRequest('image')
                ->toMediaCollection('avatar');
        }

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    /**
     * Request email confirmation before deleting the account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        $url = URL::temporarySignedRoute('profile.deletion.confirm', now()->addMinutes(30), [
            'user' => $user->id,
            'fingerprint' => hash('sha256', $user->email.'|'.$user->getAuthPassword()),
        ]);
        $user->notify(new ConfirmAccountDeletion($url));

        return Redirect::route('profile.edit')->with('status', 'deletion-email-sent');
    }
}
