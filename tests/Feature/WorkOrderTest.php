<?php

namespace Tests\Feature;

use App\Auth\Role;
use App\Customers\Customer;
use App\Technicians\Technician;
use Illuminate\Support\Facades\DB;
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

    public function test_lifecycle_and_version_checks_leave_one_event_per_committed_change(): void
    {
        $dispatcher = $this->staff(Role::Dispatcher, 'dispatch@example.test');
        $tech = $this->staff(Role::Technician, 'tech@example.test');
        $profile = Technician::query()->create(['user_id' => $tech->id]);
        $customer = Customer::query()->create(['name' => 'Example', 'email' => 'ops@example.test']);
        $id = $this->requestAs($dispatcher, 'POST', '/work-orders', ['customer_id' => $customer->id, 'title' => 'Service needed'])
            ->assertCreated()->assertJsonPath('data.status', 'open')->assertJsonPath('data.version', 1)->json('data.id');
        $path = "/work-orders/$id";

        $this->requestAs($dispatcher, 'PATCH', $path, ['title' => 'Service needed urgently', 'version' => 1])
            ->assertOk()->assertJsonPath('data.version', 2);
        $this->requestAs($dispatcher, 'PUT', "$path/assignment", ['version' => 2, 'technician_id' => $profile->id])
            ->assertOk()->assertJsonPath('data.version', 3);
        $this->requestAs($dispatcher, 'PUT', "$path/assignment", ['version' => 2, 'technician_id' => null])->assertConflict();
        $this->requestAs($dispatcher, 'DELETE', "/technicians/$profile->id")->assertConflict();
        $this->requestAs($tech, 'PATCH', "$path/status", ['version' => 3, 'status' => 'resolved'])->assertConflict();
        $this->requestAs($tech, 'PATCH', "$path/status", ['version' => 3, 'status' => 'in_progress'])
            ->assertOk()->assertJsonPath('data.version', 4);
        $this->requestAs($tech, 'PATCH', "$path/status", ['version' => 4, 'status' => 'resolved'])
            ->assertOk()->assertJsonPath('data.status', 'resolved')->assertJsonPath('data.version', 5);
        $this->requestAs($dispatcher, 'PATCH', "$path/status", ['version' => 5, 'status' => 'cancelled'])->assertConflict();
        $this->requestAs($dispatcher, 'GET', "/work-orders?status=resolved&customer_id=$customer->id")
            ->assertOk()->assertJsonPath('data.0.id', $id)->assertJsonPath('total', 1);
        $this->assertDatabaseCount('work_order_events', 4);
        $this->assertDatabaseHas('work_order_events', ['work_order_id' => $id, 'version' => 5, 'to_status' => 'resolved']);
    }

    public function test_an_event_write_failure_rolls_back_the_work_order_change(): void
    {
        $dispatcher = $this->staff(Role::Dispatcher, 'rollback@example.test');
        $customer = Customer::query()->create(['name' => 'Example', 'email' => 'ops@example.test']);
        $id = $this->requestAs($dispatcher, 'POST', '/work-orders', ['customer_id' => $customer->id, 'title' => 'Service needed'])
            ->assertCreated()->json('data.id');

        DB::table('work_order_events')->insert([
            'work_order_id' => $id, 'actor_id' => $dispatcher->id, 'version' => 2,
            'kind' => 'status', 'from_status' => 'open', 'to_status' => 'cancelled', 'created_at' => now(),
        ]);

        $this->requestAs($dispatcher, 'PATCH', "/work-orders/$id/status", ['version' => 1, 'status' => 'cancelled'])
            ->assertConflict();
        $this->assertDatabaseHas('work_orders', ['id' => $id, 'version' => 1, 'status' => 'open']);
        $this->assertDatabaseCount('work_order_events', 1);
    }
}
