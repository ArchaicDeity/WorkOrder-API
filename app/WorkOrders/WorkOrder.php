<?php

namespace App\WorkOrders;

use App\Models\User;
use App\Technicians\Technician;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class WorkOrder extends Model
{
    protected $fillable = ['customer_id', 'title', 'description'];

    protected $attributes = ['status' => 'open', 'version' => 1];

    protected function casts(): array
    {
        return ['status' => Status::class, 'version' => 'integer'];
    }

    public function scopeVisibleTo(Builder $query, User $staff): Builder
    {
        if ($staff->isDispatcher()) {
            return $query;
        }

        return $query->whereIn('technician_id', Technician::query()
            ->select('id')->where('user_id', $staff->id)->whereNull('deactivated_at'));
    }
}
