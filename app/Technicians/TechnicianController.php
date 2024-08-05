<?php

namespace App\Technicians;

use App\Auth\Role;
use App\Http\ApiInput;
use App\WorkOrders\Status;
use App\WorkOrders\WorkOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class TechnicianController
{
    public function index(Request $request): JsonResponse
    {
        $filters = ApiInput::query($request, ['active' => ['sometimes', Rule::in(['yes', 'no'])]]);
        $query = Technician::query()->with('user:id,name');
        if (($filters['active'] ?? 'yes') === 'yes') {
            $query->whereNull('deactivated_at');
        } else {
            $query->whereNotNull('deactivated_at');
        }

        return response()->json($query->orderByDesc('id')->paginate($filters['per_page'] ?? 25)->appends($filters));
    }

    public function store(Request $request): JsonResponse
    {
        $technician = Technician::query()->create(ApiInput::body($request, [
            'user_id' => [
                'required', 'integer', 'min:1',
                Rule::exists('users', 'id')->where('role', Role::Technician->value)->where('active', true),
                'unique:technicians,user_id',
            ],
            'specialty' => ['sometimes', 'nullable', 'string', 'max:120'],
        ]));

        return response()->json(['data' => $technician->refresh()->load('user:id,name')], 201);
    }

    public function show(int $technician): JsonResponse
    {
        return response()->json(['data' => Technician::query()->with('user:id,name')->findOrFail($technician)]);
    }

    public function update(Request $request, int $technician): JsonResponse
    {
        $values = ApiInput::body($request, ['specialty' => ['present', 'nullable', 'string', 'max:120']]);
        $technician = DB::transaction(function () use ($technician, $values): Technician {
            $locked = Technician::query()->lockForUpdate()->findOrFail($technician);
            abort_if($locked->deactivated_at !== null, 409, 'The technician is deactivated.');
            $locked->update($values);

            return $locked;
        }, 3);

        return response()->json(['data' => $technician->load('user:id,name')]);
    }

    public function destroy(int $technician): Response
    {
        DB::transaction(function () use ($technician): void {
            $locked = Technician::query()->lockForUpdate()->findOrFail($technician);
            $hasOpenOrders = WorkOrder::query()->where('technician_id', $locked->id)
                ->whereIn('status', [Status::Open->value, Status::InProgress->value])->exists();
            abort_if($hasOpenOrders, 409, 'The technician has work orders that are still open.');

            if ($locked->deactivated_at === null) {
                $locked->deactivated_at = now();
                $locked->save();
            }
        }, 3);

        return response()->noContent();
    }
}
