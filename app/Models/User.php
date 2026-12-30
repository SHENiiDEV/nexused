<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'surname',
        'email',
        'phone',
        'date_of_birth',
        'address_street',
        'address_city',
        'address_country',
        'address_postcode',
        'terms_accepted',
        'terms_accepted_at',
        'balance',
        'password',
        'role',
        'company_id',
        'avatar_url',
        'xp',
        'streak_days',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'date_of_birth' => 'date',
            'terms_accepted' => 'boolean',
            'terms_accepted_at' => 'datetime',
            'xp' => 'integer',
            'streak_days' => 'integer',
            'balance' => 'decimal:2',
            'password' => 'hashed',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isCorporate(): bool
    {
        return $this->role === 'corporate';
    }

    public function isStudent(): bool
    {
        return $this->role === 'student';
    }

    /**
     * Determine whether the user may open the lessons of a course.
     */
    public function canLearn(Course $course): bool
    {
        return $this->isAdmin()
            || $course->creator()->is($this)
            || $this->enrollments()->where('course_id', $course->id)->exists()
            || $this->transactions()->paidTeamLicense()->exists()
            || ($this->company?->transactions()->paidTeamLicense()->exists() ?? false);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    public function createdCourses(): HasMany
    {
        return $this->hasMany(Course::class, 'creator_id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function lessonProgress(): HasMany
    {
        return $this->hasMany(LessonProgress::class);
    }

    public function quizAttempts(): HasMany
    {
        return $this->hasMany(QuizAttempt::class);
    }
}
