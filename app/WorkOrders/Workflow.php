<?php

namespace App\WorkOrders;

use App\Customers\Customer;
use App\Models\User;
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
        return $this->change($staff, $id, $version, static function (WorkOrder $order) use ($values): void {
            abort_if($order->status->isTerminal(), 409, 'The work order is closed.');
            $order->fill($values);
        });
    }

    private function change(User $staff, int $id, int $version, callable $mutate): WorkOrder
    {
        return DB::transaction(function () use ($staff, $id, $version, $type, $mutate): WorkOrder {
            $order = WorkOrder::query()->visibleTo($staff)->lockForUpdate()->findOrFail($id);
            abort_unless($order->version === $version, 409, 'The work order changed. Fetch its current version and retry.');

            $mutate($order);
            if (!$order->isDirty()) {
                return $order;
            }

            $order->version++;
            $order->save();

            return $order;
        }, 3);
    }
}
