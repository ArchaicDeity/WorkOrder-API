<?php

namespace Database\Seeders;

use App\Auth\Role;
use App\Customers\Customer;
use App\Models\User;
use App\Technicians\Technician;
use App\WorkOrders\Workflow;
use App\WorkOrders\WorkOrder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

final class DemoSeeder extends Seeder
{
    public function run(Workflow $workflow): void
    {
        if (!app()->environment('local')) {
            throw new RuntimeException('Run the demo seed in a local environment.');
        }

        $dispatcherPassword = $this->demoPassword('WORKORDER_DEMO_DISPATCH_PASSWORD');
        $technicianPassword = $this->demoPassword('WORKORDER_DEMO_TECH_PASSWORD');
        if ($dispatcherPassword === $technicianPassword) {
            throw new RuntimeException('Use different passwords for the two demo accounts.');
        }

        DB::transaction(function () use ($workflow, $dispatcherPassword, $technicianPassword): void {
            $dispatcher = User::query()->firstOrCreate(['email' => 'dispatch@example.test'], [
                'name' => 'Demo Dispatcher', 'role' => Role::Dispatcher, 'password' => Hash::make($dispatcherPassword),
            ]);
            $staff = User::query()->firstOrCreate(['email' => 'tech@example.test'], [
                'name' => 'Demo Technician', 'role' => Role::Technician, 'password' => Hash::make($technicianPassword),
            ]);
            $technician = Technician::query()->firstOrCreate(['user_id' => $staff->id], ['specialty' => 'Network support']);
            $customer = Customer::query()->firstOrCreate(['email' => 'helpdesk@example.test'], ['name' => 'Example IT Services']);
            Customer::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail();

            $title = 'Investigate intermittent office connectivity';
            if (!WorkOrder::query()->where('customer_id', $customer->id)->where('title', $title)->exists()) {
                $order = $workflow->create(['customer_id' => $customer->id, 'title' => $title]);
                $workflow->assign($dispatcher, $order->id, $order->version, $technician->id);
            }
        }, 3);
    }

    private function demoPassword(string $name): string
    {
        $value = getenv($name);
        if ($value === false || strlen($value) < 16 || strlen($value) > 72 || str_contains($value, "\0")) {
            throw new RuntimeException("Supply $name with 16 to 72 bytes.");
        }

        return $value;
    }
}
