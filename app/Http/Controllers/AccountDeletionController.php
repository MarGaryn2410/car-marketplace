<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\DeleteAccount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class AccountDeletionController extends Controller
{
    public function show(Request $request, User $user): View
    {
        $this->authorizeDeletion($request, $user);

        return view('profile.confirm-deletion', ['confirmationUrl' => $request->fullUrl()]);
    }

    public function destroy(Request $request, User $user, DeleteAccount $deleteAccount): RedirectResponse
    {
        $this->authorizeDeletion($request, $user);
        $request->validateWithBag('userDeletion', ['password' => ['required', 'current_password']]);

        try {
            $deleteAccount->handle($user);
        } catch (Throwable $exception) {
            report($exception);
            throw ValidationException::withMessages([
                'password' => 'Account cleanup could not finish. Some content may already be removed. Please retry; contact support if this continues.',
            ])->errorBag('userDeletion');
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/')->with('success_message', 'Your account has been permanently deleted.');
    }

    private function authorizeDeletion(Request $request, User $user): void
    {
        abort_unless($request->user()->id === $user->id, 403);
        $expected = hash('sha256', $user->email.'|'.$user->getAuthPassword());
        abort_unless(hash_equals($expected, (string) $request->query('fingerprint')), 403);
    }
}
