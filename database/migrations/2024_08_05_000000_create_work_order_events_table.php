<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_order_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('work_order_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->string('kind', 20);
            $table->string('from_status', 20);
            $table->string('to_status', 20);
            $table->foreignId('from_technician_id')->nullable()->constrained('technicians')->restrictOnDelete();
            $table->foreignId('to_technician_id')->nullable()->constrained('technicians')->restrictOnDelete();
            $table->timestamp('created_at');
            $table->unique(['work_order_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_order_events');
    }
};
