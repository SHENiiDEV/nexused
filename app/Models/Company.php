<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Company extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'vat_number',
        'billing_email',
        'billing_address',
        'country_code',
        'max_seats',
        'used_seats',
    ];

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    /**
     * Get the number of seats that can still be handed out. A company has none before it pays for a team license.
     */
    public function availableSeats(): int
    {
        if (! $this->transactions()->paidTeamLicense()->exists()) {
            return 0;
        }

        return max(0, $this->max_seats - $this->used_seats);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }
}
