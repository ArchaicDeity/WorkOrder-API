<?php

namespace Tests\Feature;

use App\Auth\Role;
use App\Customers\Customer;
use App\Technicians\Technician;
use Tests\MysqlTestCase;

final class WorkOrderTest extends MysqlTestCase
{
    public function test_archived_customers_and_deactivated_technicians_cannot_receive_new_orders(): void
    {
        $dispatcher = $this->staff(Role::Dispatcher, 'dispatch@example.test');
        $tech = $this->staff(Role::Technician, 'tech@example.test');
        $profile = Technician::query()->create(['user_id' => $tech->id]);
        $customer = Customer::query()->create(['name' => 'Example', 'email' => 'ops@example.test']);
        $values = ['customer_id' => $customer->id, 'title' => 'Service needed'];
        $id = $this->requestAs($dispatcher, 'POST', '/work-orders', $values)->assertCreated()->json('data.id');

        $this->requestAs($dispatcher, 'DELETE', "/technicians/$profile->id")->assertNoContent();
        $this->requestAs($dispatcher, 'PUT', "/work-orders/$id/assignment", [
            'version' => 1, 'technician_id' => $profile->id,
        ])->assertConflict();
        $this->requestAs($dispatcher, 'DELETE', "/customers/$customer->id")->assertNoContent();
        $this->requestAs($dispatcher, 'POST', '/work-orders', $values)->assertConflict();
        $this->assertDatabaseHas('work_orders', ['id' => $id, 'version' => 1, 'technician_id' => null]);
        $this->assertDatabaseCount('work_orders', 1);
        $this->assertDatabaseCount('work_order_events', 0);
    }
}
