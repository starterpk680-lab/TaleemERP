<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Institution;
use App\Models\Role;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\SubscriptionLifecycleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PhaseSixExamsAndPaperTest extends TestCase
{
    use RefreshDatabase;

    public function test_bilingual_question_bank_and_duplicate_free_paper_generation(): void
    {
        $ownerRole = Role::create(['name' => 'Institution Owner', 'slug' => 'institution_owner', 'is_system' => true]);
        $plan = SubscriptionPlan::create([
            'name' => 'Professional',
            'slug' => 'professional',
            'price_monthly_pkr' => 5000,
            'price_yearly_pkr' => 50000,
            'max_students' => 400,
            'max_staff' => 50,
            'max_branches' => 2,
        ]);

        $inst = Institution::create(['name' => 'Exam School', 'slug' => 'exam-school', 'institution_type' => 'school', 'email' => 'ex@pk.com', 'status' => 'active']);
        $branch = Branch::create(['institution_id' => $inst->id, 'name' => 'Main Campus', 'is_main' => true, 'status' => 'active']);
        app(SubscriptionLifecycleService::class)->activateTrial($inst, $plan->id);

        $owner = User::create([
            'institution_id' => $inst->id,
            'default_branch_id' => $branch->id,
            'role_id' => $ownerRole->id,
            'name' => 'Owner',
            'email' => 'owner@ex.pk',
            'password' => Hash::make('Pass@1234'),
            'is_active' => true,
        ]);

        $q1 = $this->actingAs($owner, 'sanctum')->postJson('/api/v1/app/exam-school/questions', [
            'subject_name' => 'Physics',
            'question_type' => 'short',
            'difficulty' => 'easy',
            'marks' => 2,
            'language_mode' => 'bilingual',
            'question_text_en' => 'Define Newton Second Law of Motion.',
            'question_text_ur' => 'نیوٹن کے حرکت کے دوسرے قانون کی تعریف کریں۔',
        ]);
        $q1->assertStatus(201);
        $id1 = $q1->json('data.id');

        // Pass duplicate IDs; backend deduplicates automatically
        $paper = $this->actingAs($owner, 'sanctum')->postJson('/api/v1/app/exam-school/papers/generate', [
            'title' => 'Mid-Term Physics Paper',
            'subject_name' => 'Physics',
            'layout_mode' => 'bilingual',
            'question_ids' => [$id1, $id1],
        ]);
        $paper->assertStatus(201);
        $this->assertCount(1, $paper->json('data.items'));
        $this->assertEquals(2, (float) $paper->json('data.total_marks'));
    }
}
