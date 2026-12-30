<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\Quiz;
use App\Models\Transaction;
use App\Models\User;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class CoursePlayerTest extends TestCase
{
    public function test_course_player_accessible_for_authenticated_student(): void
    {
        $student = User::firstWhere('role', 'student');
        $course = Course::first();

        $response = $this->actingAs($student)
            ->get("/learn/{$course->slug}");

        $response->assertStatus(200);
    }

    public function test_student_can_complete_lesson_via_api(): void
    {
        $student = User::firstWhere('role', 'student');
        $lesson = Lesson::first();

        $response = $this->actingAs($student)
            ->postJson("/learn/lessons/{$lesson->id}/complete");

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);
    }

    public function test_student_can_submit_quiz_and_receive_instant_explanation(): void
    {
        $student = User::firstWhere('role', 'student');
        $quiz = Quiz::first();
        $this->assertNotNull($quiz);

        $correctOption = $quiz->options()->where('is_correct', true)->first();
        $this->assertNotNull($correctOption);

        $response = $this->actingAs($student)
            ->postJson("/learn/quizzes/{$quiz->id}/submit", [
                'quiz_option_id' => $correctOption->id,
            ]);

        $response->assertStatus(200);
        $response->assertJson([
            'is_correct' => true,
            'selected_option_id' => $correctOption->id,
        ]);
        $this->assertNotEmpty($response->json('explanation'));
    }

    public function test_course_player_sends_a_user_without_a_purchase_to_the_course_page(): void
    {
        $user = User::factory()->create();
        $course = Course::first();

        $response = $this->actingAs($user)->get("/learn/{$course->slug}");

        $response->assertRedirect("/courses/{$course->slug}");
        $response->assertSessionHas('error');
        $this->assertDatabaseMissing('enrollments', ['user_id' => $user->id]);
    }

    public function test_course_player_opens_for_an_admin_without_a_purchase(): void
    {
        $course = Course::first();

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get("/learn/{$course->slug}")
            ->assertOk();
    }

    #[TestWith(['completed', true])]
    #[TestWith(['pending', false])]
    public function test_course_player_opens_for_team_members_only_after_the_team_license_is_paid(
        string $licenseStatus,
        bool $opens
    ): void {
        $company = Company::create(['name' => 'Northwind Training', 'billing_email' => 'billing@northwind.example']);
        $employee = User::factory()->create(['company_id' => $company->id]);
        Transaction::create([
            'user_id' => User::factory()->create(['company_id' => $company->id, 'role' => 'corporate'])->id,
            'company_id' => $company->id,
            'amount' => 367.50,
            'payment_gateway' => 'paytech',
            'status' => $licenseStatus,
            'transaction_ref' => 'TXN-TEAM-LICENSE',
            'metadata' => ['type' => 'b2b_license', 'seats' => 10],
        ]);
        $course = Course::first();

        $response = $this->actingAs($employee)->get("/learn/{$course->slug}");

        $opens
            ? $response->assertOk()
            : $response->assertRedirect("/courses/{$course->slug}");
    }

    public function test_course_player_opens_for_a_team_license_buyer_without_a_company(): void
    {
        $buyer = User::factory()->create();
        Transaction::create([
            'user_id' => $buyer->id,
            'amount' => 367.50,
            'payment_gateway' => 'paytech',
            'status' => 'completed',
            'transaction_ref' => 'TXN-TEAM-NO-COMPANY',
            'metadata' => ['type' => 'b2b_license', 'seats' => 10],
        ]);

        $this->actingAs($buyer)
            ->get('/learn/'.Course::first()->slug)
            ->assertOk();
    }

    public function test_lesson_completion_returns_403_without_a_purchase(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson('/learn/lessons/'.Lesson::first()->id.'/complete')
            ->assertForbidden();

        $this->assertDatabaseMissing('lesson_progress', ['user_id' => $user->id]);
    }

    public function test_quiz_answer_returns_403_without_a_purchase(): void
    {
        $quiz = Quiz::first();

        $this->actingAs(User::factory()->create())
            ->postJson("/learn/quizzes/{$quiz->id}/submit", ['quiz_option_id' => $quiz->options()->first()->id])
            ->assertForbidden()
            ->assertJsonMissingPath('explanation');
    }
}
