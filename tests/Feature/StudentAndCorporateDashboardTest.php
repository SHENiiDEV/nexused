<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Invoice;
use App\Models\Transaction;
use App\Models\User;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class StudentAndCorporateDashboardTest extends TestCase
{
    public function test_guest_cannot_access_student_dashboard(): void
    {
        $response = $this->get('/dashboard');
        $response->assertRedirect('/login');
    }

    public function test_student_can_view_dashboard_with_gamification_levels(): void
    {
        $user = User::factory()->create([
            'role' => 'student',
            'xp' => 1500,
            'streak_days' => 4,
        ]);

        $response = $this->actingAs($user)->get('/dashboard');
        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Student/Dashboard')
            ->has('gamification')
            ->where('gamification.level', 3) // 1500 XP is Level 3 (Systems Architect)
            ->where('gamification.rank_title', 'Systems Architect')
            ->has('coursesInProgress')
            ->has('completedCertificates')
        );
    }

    public function test_student_dashboard_shows_topic_and_duration_of_enrolled_and_recommended_courses(): void
    {
        $user = User::factory()->create(['role' => 'student']);
        $enrolledCourse = Course::create([
            'creator_id' => $user->id,
            'title' => 'English A1',
            'slug' => 'english-a1',
            'description' => 'Course description',
            'price' => 29.00,
            'status' => 'published',
            'topic' => 'English Language & Communication',
            'estimated_hours' => 6,
        ]);
        Enrollment::create(['user_id' => $user->id, 'course_id' => $enrolledCourse->id]);
        $recommendedCourse = Course::where('status', 'published')->whereKeyNot($enrolledCourse->id)->firstOrFail();

        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertInertia(fn ($page) => $page
            ->where('coursesInProgress.0.category', 'English Language & Communication')
            ->where('coursesInProgress.0.duration_hours', 6)
            ->where('recommendedCourses.0.category', $recommendedCourse->topic)
            ->where('recommendedCourses.0.duration_hours', $recommendedCourse->estimated_hours)
        );
    }

    public function test_corporate_dashboard_redirects_if_user_has_no_company(): void
    {
        $user = User::factory()->create([
            'role' => 'corporate',
            'company_id' => null,
        ]);

        $response = $this->actingAs($user)->get('/corporate/dashboard');
        $response->assertRedirect('/dashboard');
        $response->assertSessionHas('error');
    }

    public function test_corporate_dashboard_accessible_when_user_has_company(): void
    {
        $company = Company::create([
            'name' => 'TechCorp Solutions',
            'vat_number' => 'DE123456789',
            'billing_email' => 'admin@techcorp.de',
            'country_code' => 'DE',
            'max_seats' => 15,
            'used_seats' => 1,
        ]);

        $user = User::factory()->create([
            'role' => 'corporate',
            'company_id' => $company->id,
        ]);

        $response = $this->actingAs($user)->get('/corporate/dashboard');
        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Corporate/Dashboard')
            ->where('organization.name', 'TechCorp Solutions')
            ->where('company.name', config('company.name'))
            ->missing('availableUsers')
        );
    }

    public function test_corporate_admin_can_add_existing_platform_user_to_roster(): void
    {
        $company = Company::create([
            'name' => 'CloudCorp Enterprise',
            'vat_number' => 'DE987654321',
            'billing_email' => 'corp@cloudcorp.de',
            'country_code' => 'DE',
            'max_seats' => 5,
            'used_seats' => 1,
        ]);

        $admin = User::factory()->create([
            'role' => 'corporate',
            'company_id' => $company->id,
        ]);
        $this->payTeamLicense($admin);

        $platformStudent = User::factory()->create([
            'name' => 'Alice',
            'email' => 'alice.dev@nexus.test',
            'role' => 'student',
            'company_id' => null,
        ]);

        $course = Course::first() ?? Course::factory()->create(['status' => 'published']);

        $response = $this->actingAs($admin)->post('/corporate/add-platform-user', [
            'email' => $platformStudent->email,
            'course_id' => $course->id,
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $platformStudent->refresh();
        $this->assertEquals($company->id, $platformStudent->company_id);

        $company->refresh();
        $this->assertEquals(2, $company->used_seats);

        $enrollment = Enrollment::where('user_id', $platformStudent->id)
            ->where('course_id', $course->id)
            ->first();
        $this->assertNotNull($enrollment);
    }

    #[TestWith(['/corporate/add-platform-user'])]
    #[TestWith(['/corporate/invite'])]
    public function test_company_cannot_hand_out_seats_before_a_team_license_is_paid(string $uri): void
    {
        $owner = $this->companyOwner(['max_seats' => 10, 'used_seats' => 1]);
        $student = User::factory()->create(['role' => 'student']);

        $response = $this->actingAs($owner)->post($uri, [
            'name' => 'New Colleague',
            'email' => $uri === '/corporate/invite' ? 'colleague@northwind.example' : $student->email,
            'course_id' => Course::first()->id,
        ]);

        $response->assertSessionHasErrors('seats');
        $this->assertSame(1, $owner->company->refresh()->used_seats);
        $this->assertDatabaseMissing('enrollments', ['company_id' => $owner->company_id]);
    }

    public function test_company_can_hand_out_exactly_the_seats_it_paid_for(): void
    {
        config(['services.paytech.signing_key' => 'test_shop_signing_key']);
        $owner = $this->companyOwner(['max_seats' => 1, 'used_seats' => 1]);
        $license = $this->payTeamLicense($owner, ['status' => 'pending']);
        $body = json_encode(['referenceId' => $license->transaction_ref, 'state' => 'COMPLETED']);

        $this->call('POST', '/webhooks/paytech', server: [
            'HTTP_SIGNATURE' => hash_hmac('sha256', $body, 'test_shop_signing_key'),
            'CONTENT_TYPE' => 'application/json',
        ], content: $body)->assertOk();

        $this->actingAs($owner)
            ->get('/corporate/dashboard')
            ->assertInertia(fn ($page) => $page->where('availableSeats', 10));
    }

    #[TestWith(['another company'])]
    #[TestWith(['admin'])]
    #[TestWith(['unknown'])]
    public function test_company_can_add_only_a_learner_without_a_company(string $target): void
    {
        $owner = $this->companyOwner(['max_seats' => 11, 'used_seats' => 1]);
        $this->payTeamLicense($owner);
        $otherCompanyId = $this->companyOwner()->company_id;
        $email = match ($target) {
            'another company' => User::factory()->create(['role' => 'student', 'company_id' => $otherCompanyId])->email,
            'admin' => User::factory()->create(['role' => 'admin'])->email,
            'unknown' => 'nobody@northwind.example',
        };

        $response = $this->actingAs($owner)->post('/corporate/add-platform-user', ['email' => $email]);

        $response->assertSessionHasErrors('email');
        $this->assertSame(1, $owner->company->users()->count());
        $this->assertSame(1, $owner->company->refresh()->used_seats);
    }

    #[TestWith(['download'])]
    #[TestWith(['ubl'])]
    public function test_invoice_returns_404_outside_its_company(string $document): void
    {
        $companyInvoice = Invoice::whereNotNull('company_id')->firstOrFail();
        $personalInvoice = Invoice::create([
            'user_id' => User::factory()->create()->id,
            'invoice_number' => 'NEX-INV-PERSONAL',
            'amount' => 49.00,
            'customer_name' => 'Private Buyer',
            'issued_at' => now(),
        ]);

        $this->actingAs($this->companyOwner())
            ->get("/corporate/invoices/{$companyInvoice->id}/{$document}")
            ->assertNotFound();
        $this->actingAs(User::factory()->create(['company_id' => null]))
            ->get("/corporate/invoices/{$personalInvoice->id}/{$document}")
            ->assertNotFound();
    }

    public function test_invoice_opens_for_its_own_company(): void
    {
        $invoice = Invoice::whereNotNull('company_id')->firstOrFail();

        $this->actingAs(User::firstWhere('role', 'corporate'))
            ->get("/corporate/invoices/{$invoice->id}/download")
            ->assertOk()
            ->assertSee($invoice->invoice_number);
    }

    /**
     * @param  array<string, int>  $seats
     */
    private function companyOwner(array $seats = []): User
    {
        $company = Company::create([
            'name' => 'Northwind Training',
            'billing_email' => 'billing@northwind.example',
            ...$seats,
        ]);

        return User::factory()->create(['role' => 'corporate', 'company_id' => $company->id]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function payTeamLicense(User $owner, array $attributes = []): Transaction
    {
        return Transaction::create([
            'user_id' => $owner->id,
            'company_id' => $owner->company_id,
            'amount' => 367.50,
            'payment_gateway' => 'paytech',
            'status' => 'completed',
            'transaction_ref' => 'TXN-TEAM-'.$owner->company_id,
            'metadata' => ['type' => 'b2b_license', 'seats' => 10],
            ...$attributes,
        ]);
    }
}
