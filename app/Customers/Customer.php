<?php

namespace App\Customers;

use Illuminate\Database\Eloquent\Model;

final class Customer extends Model
{
    protected $fillable = ['name', 'email'];

    protected function casts(): array
    {
        return ['archived_at' => 'immutable_datetime'];
    }
}
