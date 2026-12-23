<?php

namespace App\Http\Controllers;

use App\Http\Requests\UserRequest;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $term = trim($request->string('q')->toString());
        $like = '%'.addcslashes($term, '%_\\').'%';

        return view('users.index', ['users' => User::with('branch')
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('email', 'like', $like)))
            ->when(in_array($request->query('role'), ['admin', 'manager', 'cashier'], true), fn ($q) => $q->where('role', $request->query('role')))
            ->when(in_array($request->query('state'), ['active', 'inactive'], true), fn ($q) => $q->where('is_active', $request->query('state') === 'active'))
            ->orderBy('name')->paginate(25)->withQueryString()]);
    }

    public function create(): View
    {
        return view('users.form', ['user' => new User(['role' => 'cashier', 'is_active' => true]), 'branches' => Branch::orderBy('name')->get()]);
    }

    public function store(UserRequest $request): RedirectResponse
    {
        User::create($request->validated()); // el password se hashea por el cast del modelo

        return redirect()->route('users.index')->with('status', 'Usuario creado.');
    }

    public function edit(User $user): View
    {
        return view('users.form', ['user' => $user, 'branches' => Branch::orderBy('name')->get()]);
    }

    public function update(UserRequest $request, User $user): RedirectResponse
    {
        $data = $request->validated();

        // Evita quedarse sin acceso: no puedes desactivarte ni quitarte el rol de admin
        if ($user->is($request->user()) && (! $data['is_active'] || $data['role'] !== 'admin')) {
            return back()->withInput()->withErrors('No puedes desactivar tu propio usuario ni quitarte el rol de administrador.');
        }

        if (empty($data['password'])) {
            unset($data['password']);
        }
        $user->update($data);

        return redirect()->route('users.index')->with('status', 'Usuario actualizado.');
    }
}
