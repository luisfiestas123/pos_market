<?php

namespace App\Http\Controllers;

use App\Services\DatabaseReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class SystemResetController extends Controller
{
    public function edit(Request $request, DatabaseReset $reset): View
    {
        abort_unless(config('casamarket.allow_reset'), 404);

        $keepCategories = $request->boolean('keep_categories');
        $keepAi = $request->boolean('keep_ai', true);

        return view('settings.reset', [
            'preview' => $reset->preview($keepCategories, $keepAi),
            'keepCategories' => $keepCategories,
            'keepAi' => $keepAi,
        ]);
    }

    public function reset(Request $request, DatabaseReset $reset): RedirectResponse
    {
        abort_unless(config('casamarket.allow_reset'), 404);

        $data = $request->validate([
            'password' => ['required', 'string'],
            'confirm' => ['required', 'in:REINICIAR'],
            'keep_categories' => ['nullable', 'boolean'],
            'keep_ai' => ['nullable', 'boolean'],
        ], ['confirm.in' => 'Escribe REINICIAR en mayúsculas para confirmar.']);

        if (! Hash::check($data['password'], $request->user()->password)) {
            return back()->withErrors(['password' => 'La contraseña no es correcta.'])->withInput($request->except('password'));
        }

        $cleared = $reset->run($request->user(), $request->boolean('keep_categories'), $request->boolean('keep_ai'));

        Log::warning('Reinicio de datos ejecutado', ['user_id' => $request->user()->id, 'tables' => $cleared]);

        return redirect()->route('system.reset.edit')->with('status', 'Datos reiniciados. Empiezas desde cero con tu usuario administrador.');
    }
}