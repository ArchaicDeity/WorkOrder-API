<?php

namespace App\Technicians;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class Technician extends Model
{
    protected $fillable = ['user_id', 'specialty'];

    protected function casts(): array
    {
        return ['deactivated_at' => 'immutable_datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
