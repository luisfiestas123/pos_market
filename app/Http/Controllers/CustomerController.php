<?php

namespace App\Http\Controllers;

use App\Http\Requests\CustomerRequest;
use App\Models\Customer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function index(Request $request): View
    {
        $term = $request->string('q')->toString();

        $customers = Customer::query()
            ->when($term, fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', '%'.addcslashes($term, '%_\\').'%')->orWhere('doc_number', $term)->orWhere('phone', 'like', '%'.addcslashes($term, '%_\\').'%')))
            ->when($request->boolean('wholesale'), fn ($q) => $q->where('is_wholesale', true))
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('customers.index', compact('customers'));
    }

    public function create(): View
    {
        return view('customers.form', ['customer' => new Customer(['doc_type' => '1', 'is_active' => true])]);
    }

    public function store(CustomerRequest $request): RedirectResponse
    {
        $data = $request->validated();

        // Si ese documento pertenece a un cliente eliminado, se recupera en vez de duplicarlo
        $deleted = filled($data['doc_number'] ?? null)
            ? Customer::onlyTrashed()->where('doc_type', $data['doc_type'])->where('doc_number', $data['doc_number'])->first()
            : null;

        if ($deleted) {
            $deleted->restore();
            $deleted->update($data);
        } else {
            Customer::create($data);
        }

        return redirect()->route('customers.index')->with('status', 'Cliente creado.');
    }

    public function edit(Customer $customer): View
    {
        return view('customers.form', compact('customer'));
    }

    public function update(CustomerRequest $request, Customer $customer): RedirectResponse
    {
        $customer->update($request->validated());

        return redirect()->route('customers.index')->with('status', 'Cliente actualizado.');
    }

    public function destroy(Customer $customer): RedirectResponse
    {
        if ($customer->doc_type === '0' && ! $customer->doc_number) {
            return back()->withErrors('El cliente genérico se usa en las ventas sin identificar: no se puede eliminar.');
        }

        $customer->delete();

        return redirect()->route('customers.index')->with('status', 'Cliente eliminado.');
    }
}
