<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCustomerRequest;
use App\Http\Requests\UpdateCustomerRequest;
use App\Http\Resources\CustomerResource;
use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class CustomerController extends Controller
{
    /**
     * Elenco paginato in ordine alfabetico, con ricerca libera (?search=).
     * Le aziende si ordinano per ragione sociale, le persone per cognome.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Customer::class);

        $customers = Customer::query()
            ->when($request->filled('search'), fn ($query) => $query->search($request->string('search')->trim()->value()))
            ->withCount('invoices')
            ->orderByRaw('COALESCE(company_name, last_name)')
            ->orderBy('id')
            ->paginate(min(max($request->integer('per_page', 15), 1), 100));

        return CustomerResource::collection($customers);
    }

    public function store(StoreCustomerRequest $request): CustomerResource
    {
        $customer = Customer::create($request->validated());

        return new CustomerResource($customer);
    }

    public function show(Customer $customer): CustomerResource
    {
        Gate::authorize('view', $customer);

        return new CustomerResource($customer->loadCount('invoices'));
    }

    public function update(UpdateCustomerRequest $request, Customer $customer): CustomerResource
    {
        $customer->update($request->validated());

        return new CustomerResource($customer->loadCount('invoices'));
    }

    /**
     * Solo i clienti senza fatture: lo controlla la policy, e la foreign key
     * con restrictOnDelete fa da rete di sicurezza nel database.
     */
    public function destroy(Customer $customer): Response
    {
        Gate::authorize('delete', $customer);

        $customer->delete();

        return response()->noContent();
    }
}
