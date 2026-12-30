<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Transaction extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'course_id',
        'company_id',
        'amount',
        'currency',
        'payment_gateway',
        'status',
        'transaction_ref',
        'signature',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'metadata' => 'array',
        ];
    }

    /**
     * Limit the query to paid team licenses. They cover the whole catalog.
     *
     * @param  Builder<Transaction>  $query
     */
    public function scopePaidTeamLicense(Builder $query): void
    {
        $query->where('metadata->type', 'b2b_license')
            ->whereIn('status', ['completed', 'processed']);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'transaction_ref', 'reference');
    }
}
