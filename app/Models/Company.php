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
     * Team licenses cover the whole catalog, so one paid license opens every course to the team.
     */
    public function hasPaidLicense(): bool
    {
        return $this->transactions()
            ->where('metadata->type', 'b2b_license')
            ->whereIn('status', ['completed', 'processed'])
            ->exists();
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
