<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BillingPlanHistory extends Model
{
    protected $fillable = [
        'customer_subscription_id', 'from_plan_id', 'to_plan_id', 'changed_by', 'reason', 'changed_at',
    ];

    protected function casts(): array
    {
        return [
            'changed_at' => 'datetime',
        ];
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(CustomerSubscription::class, 'customer_subscription_id');
    }

    public function fromPlan(): BelongsTo
    {
        return $this->belongsTo(ServicePlan::class, 'from_plan_id');
    }

    public function toPlan(): BelongsTo
    {
        return $this->belongsTo(ServicePlan::class, 'to_plan_id');
    }
}
