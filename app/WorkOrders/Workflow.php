<?php

namespace App\WorkOrders;

use App\Auth\Role;
use App\Customers\Customer;
use App\Models\User;
use App\Technicians\Technician;
use Illuminate\Support\Facades\DB;

final class Workflow
{
    public function create(array $values): WorkOrder
    {
        return DB::transaction(function () use ($values): WorkOrder {
            $customer = Customer::query()->lockForUpdate()->findOrFail($values['customer_id']);
            abort_if($customer->archived_at !== null, 409, 'The customer is archived.');

            return WorkOrder::query()->create($values)->refresh();
        }, 3);
    }

    public function edit(User $staff, int $id, int $version, array $values): WorkOrder
    {
        return $this->change($staff, $id, $version, 'updated', static function (WorkOrder $order) use ($values): void {
            abort_if($order->status->isTerminal(), 409, 'The work order is closed.');
            $order->fill($values);
        });
    }

    public function assign(User $staff, int $id, int $version, ?int $technicianId): WorkOrder
    {
        return $this->change($staff, $id, $version, 'assignment', static function (WorkOrder $order) use ($technicianId): void {
            abort_unless($order->status === Status::Open, 409, 'Only open work orders can change assignment.');

            if ($technicianId !== null) {
                // Serialize assignment with technician deactivation.
                $technician = Technician::query()->with('user:id,active,role')->lockForUpdate()->findOrFail($technicianId);
                abort_if(
                    $technician->deactivated_at !== null || !$technician->user->active || $technician->user->role !== Role::Technician,
                    409,
                    'The technician is unavailable.',
                );
            }

            $order->technician_id = $technicianId;
        });
    }

    public function transition(User $staff, int $id, int $version, Status $next): WorkOrder
    {
        abort_unless(
            $staff->isDispatcher() ? $next === Status::Cancelled : $next !== Status::Cancelled,
            403,
            'This role cannot perform the requested transition.',
        );

        return $this->change($staff, $id, $version, 'status', static function (WorkOrder $order) use ($next): void {
            $allowed = match ($order->status) {
                Status::Open => [Status::InProgress, Status::Cancelled],
                Status::InProgress => [Status::Resolved, Status::Cancelled],
                default => [],
            };
            abort_unless(in_array($next, $allowed, true), 409, 'This status transition is not allowed.');
            $order->status = $next;
        });
    }

    private function change(User $staff, int $id, int $version, string $type, callable $mutate): WorkOrder
    {
        return DB::transaction(function () use ($staff, $id, $version, $type, $mutate): WorkOrder {
            $order = WorkOrder::query()->visibleTo($staff)->lockForUpdate()->findOrFail($id);
            abort_unless($order->version === $version, 409, 'The work order changed. Fetch its current version and retry.');

            $previousStatus = $order->status;
            $previousTechnician = $order->technician_id;
            $mutate($order);
            if (!$order->isDirty()) {
                return $order;
            }

            $order->version++;
            $order->save();
            DB::table('work_order_events')->insert([
                'work_order_id' => $order->id,
                'actor_id' => $staff->id,
                'version' => $order->version,
                'kind' => $type,
                'from_status' => $previousStatus->value,
                'to_status' => $order->status->value,
                'from_technician_id' => $previousTechnician,
                'to_technician_id' => $order->technician_id,
                'created_at' => now(),
            ]);

            return $order;
        }, 3);
    }
}
