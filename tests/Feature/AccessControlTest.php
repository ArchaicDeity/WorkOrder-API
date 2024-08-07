<?php

namespace Tests\Feature;

use App\Auth\Role;
use App\Customers\Customer;
use App\Technicians\Technician;
use Tests\MysqlTestCase;

final class AccessControlTest extends MysqlTestCase
{
    public function test_cross_technician_and_disabled_staff_requests_cannot_change_business_records(): void
    {
        $dispatcher = $this->staff(Role::Dispatcher, 'dispatch@example.test');
        $owner = $this->staff(Role::Technician, 'owner@example.test');
        $other = $this->staff(Role::Technician, 'other@example.test');
        $profile = Technician::query()->create(['user_id' => $owner->id]);
        Technician::query()->create(['user_id' => $other->id]);
        $customer = Customer::query()->create(['name' => 'Example', 'email' => 'ops@example.test']);
        $id = $this->requestAs($dispatcher, 'POST', '/work-orders', ['customer_id' => $customer->id, 'title' => 'Service needed'])
            ->assertCreated()->json('data.id');
        $path = "/work-orders/$id";
        $this->requestAs($dispatcher, 'PUT', "$path/assignment", ['version' => 1, 'technician_id' => $profile->id])
            ->assertOk();

        $this->requestAs($other, 'GET', '/work-orders?technician_id='.$profile->id)->assertOk()->assertJsonPath('total', 0);
        $this->requestAs($other, 'GET', $path)->assertNotFound();
        $this->requestAs($other, 'PATCH', "$path/status", ['version' => 2, 'status' => 'in_progress'])->assertNotFound();
        $this->requestAs($owner, 'PATCH', "$path/status", ['version' => 2, 'status' => 'cancelled'])->assertForbidden();
        $this->requestAs($owner, 'PUT', "$path/assignment", ['version' => 2, 'technician_id' => null])->assertForbidden();
        $this->requestAs($owner, 'PATCH', "/customers/$customer->id", ['name' => 'Unauthorized'])->assertForbidden();
        $this->requestAs($owner, 'GET', '/customers/999999')->assertForbidden();
        $disabledToken = $owner->createToken('disabled')->plainTextToken;
        $owner->forceFill(['active' => false])->save();
        $this->requestWithToken($disabledToken, 'PATCH', "$path/status", ['version' => 2, 'status' => 'in_progress'])->assertUnauthorized();

        $this->assertDatabaseHas('work_orders', ['id' => $id, 'technician_id' => $profile->id, 'version' => 2, 'status' => 'open']);
        $this->assertDatabaseHas('customers', ['id' => $customer->id, 'name' => 'Example']);
        $this->assertDatabaseCount('work_order_events', 1);
    }
}
