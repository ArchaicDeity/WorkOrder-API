<?php

namespace App\Customers;

use App\Http\ApiInput;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class CustomerController
{
    public function index(Request $request): JsonResponse
    {
        $filters = ApiInput::query($request, ['archived' => ['sometimes', Rule::in(['yes', 'no'])]]);
        $query = Customer::query();
        if (($filters['archived'] ?? 'no') === 'yes') {
            $query->whereNotNull('archived_at');
        } else {
            $query->whereNull('archived_at');
        }

        return response()->json($query->orderByDesc('id')->paginate($filters['per_page'] ?? 25)->appends($filters));
    }

    public function store(Request $request): JsonResponse
    {
        $customer = Customer::query()->create(ApiInput::body($request, [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email:rfc', 'max:254', 'unique:customers,email'],
        ]));

        return response()->json(['data' => $customer->refresh()], 201);
    }

    public function show(int $customer): JsonResponse
    {
        return response()->json(['data' => Customer::query()->findOrFail($customer)]);
    }

    public function update(Request $request, int $customer): JsonResponse
    {
        $values = ApiInput::body($request, [
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'email' => ['sometimes', 'required', 'string', 'email:rfc', 'max:254', Rule::unique('customers')->ignore($customer)],
        ]);
        abort_if($values === [], 422, 'Supply at least one field to update.');

        $customer = DB::transaction(function () use ($customer, $values): Customer {
            $locked = Customer::query()->lockForUpdate()->findOrFail($customer);
            abort_if($locked->archived_at !== null, 409, 'The customer is archived.');
            $locked->update($values);

            return $locked;
        }, 3);

        return response()->json(['data' => $customer]);
    }

    public function destroy(int $customer): Response
    {
        Customer::query()->findOrFail($customer);
        Customer::query()->whereKey($customer)->whereNull('archived_at')->update(['archived_at' => now()]);

        return response()->noContent();
    }
}
