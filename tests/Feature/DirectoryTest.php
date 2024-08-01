<?php

namespace Tests\Feature;

use App\Auth\Role;
use Tests\MysqlTestCase;

final class DirectoryTest extends MysqlTestCase
{
    public function test_customers_are_validated_paginated_and_archived(): void
    {
        $staff = $this->staff(Role::Dispatcher, 'directory@example.test');
        $id = $this->requestAs($staff, 'POST', '/customers', ['name' => 'Example Networks', 'email' => 'ops@example.test'])
            ->assertCreated()->json('data.id');
        $this->requestAs($staff, 'POST', '/customers', ['name' => 'Duplicate', 'email' => 'ops@example.test'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->requestAs($staff, 'PATCH', "/customers/$id", ['name' => 'Example IT'])
            ->assertOk()->assertJsonPath('data.name', 'Example IT');
        $this->requestAs($staff, 'POST', '/customers', ['name' => 'Another Example', 'email' => 'another@example.test'])
            ->assertCreated();
        $this->requestAs($staff, 'GET', '/customers?per_page=1&page=2')->assertOk()
            ->assertJsonPath('data.0.id', $id)->assertJsonPath('total', 2);
        $this->requestAs($staff, 'GET', '/customers?per_page=101')->assertUnprocessable();
        $this->requestAs($staff, 'DELETE', "/customers/$id")->assertNoContent();
        $this->requestAs($staff, 'GET', '/customers?archived=yes')->assertOk()->assertJsonPath('data.0.id', $id);
        $this->requestAs($staff, 'PATCH', "/customers/$id", ['name' => 'Archived'])->assertConflict();
    }

    public function test_technician_profiles_require_eligible_staff_and_do_not_expose_credentials(): void
    {
        $dispatcher = $this->staff(Role::Dispatcher, 'dispatcher@example.test');
        $staff = $this->staff(Role::Technician, 'tech@example.test');
        $this->requestAs($dispatcher, 'POST', '/technicians', ['user_id' => $dispatcher->id])
            ->assertUnprocessable()->assertJsonValidationErrors('user_id');
        $id = $this->requestAs($dispatcher, 'POST', '/technicians', ['user_id' => $staff->id, 'specialty' => 'Networks'])
            ->assertCreated()->assertJsonMissingPath('data.user.email')->assertJsonMissingPath('data.user.password')->json('data.id');
        $this->requestAs($dispatcher, 'PATCH', "/technicians/$id", ['specialty' => 'Hardware'])
            ->assertOk()->assertJsonPath('data.specialty', 'Hardware');
        $this->requestAs($dispatcher, 'DELETE', "/technicians/$id")->assertNoContent();
        $this->requestAs($dispatcher, 'GET', '/technicians?active=no')->assertOk()->assertJsonPath('data.0.id', $id);
    }
}
