<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Models\CashSession;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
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
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        if ($reason = $this->cannotDelete($user)) {
            return back()->withErrors(['password' => $reason], 'userDeletion');
        }

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }

    /** Motivo por el que la cuenta no puede eliminarse, o null si se puede. */
    private function cannotDelete(User $user): ?string
    {
        if ($user->isAdmin() && ! User::where('role', 'admin')->where('is_active', true)->whereKeyNot($user->id)->exists()) {
            return 'Eres el único administrador activo: crea otro antes de eliminar tu cuenta.';
        }

        $hasHistory = Sale::where('user_id', $user->id)->exists()
            || CashSession::where('user_id', $user->id)->exists()
            || Purchase::where('user_id', $user->id)->exists();

        return $hasHistory ? 'Tu cuenta tiene ventas, cajas o compras registradas y no se puede eliminar. Pide a un administrador que la desactive.' : null;
    }
}
