<?php

namespace App\Http\Controllers\Api\V1\Public;

use App\Http\Controllers\Controller;
use App\Models\CmsSection;
use App\Models\ContactInquiry;
use App\Models\Institution;
use App\Models\InstitutionApplication;
use App\Models\SubscriptionPlan;
use App\Models\Testimonial;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PublicSiteController extends Controller
{
    public function cms(): JsonResponse
    {
        $sections = CmsSection::where('is_active', true)
            ->orderBy('sort_order')
            ->get()
            ->keyBy('section_key');

        $testimonials = Testimonial::where('is_published', true)
            ->orderBy('sort_order')
            ->get();

        // Public plans: strictly omit PKR prices per "Contact for Quote" rule
        $plans = SubscriptionPlan::where('is_active', true)
            ->orderBy('sort_order')
            ->get(['id', 'name', 'slug', 'description', 'max_students', 'max_staff', 'max_branches', 'features_json']);

        return response()->json([
            'data' => [
                'sections' => $sections,
                'testimonials' => $testimonials,
                'plans' => $plans,
            ],
        ]);
    }

    public function checkSlug(Request $request): JsonResponse
    {
        $raw = (string) $request->query('slug', '');
        $slug = Str::slug($raw);

        if (strlen($slug) < 3 || strlen($slug) > 80) {
            return response()->json([
                'available' => false,
                'slug' => $slug,
                'message' => 'Slug must be between 3 and 80 URL-safe characters.',
            ], 422);
        }

        $exists = Institution::where('slug', $slug)->exists()
            || InstitutionApplication::where('slug', $slug)->whereIn('status', ['pending', 'approved'])->exists();

        return response()->json([
            'available' => !$exists,
            'slug' => $slug,
            'workspace_url' => 'yourdomain.store/app/'.$slug,
            'message' => $exists ? 'This institution URL is already taken or pending.' : 'URL is available!',
        ]);
    }

    public function submitApplication(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'institution_name' => ['required', 'string', 'min:3', 'max:180'],
            'slug' => ['required', 'string', 'min:3', 'max:120', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'institution_type' => ['required', 'in:school,academy,coaching,tuition,institute'],
            'owner_name' => ['required', 'string', 'min:2', 'max:150'],
            'email' => ['required', 'email', 'max:180'],
            'phone' => ['required', 'string', 'min:7', 'max:40'],
            'city' => ['nullable', 'string', 'max:100'],
            'estimated_students' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'requested_plan_id' => ['nullable', 'exists:subscription_plans,id'],
        ]);

        $slug = Str::slug($validated['slug']);
        $emailAlreadyRegistered = \App\Models\User::where('email', $validated['email'])->exists()
            || Institution::where('email', $validated['email'])->exists()
            || InstitutionApplication::where('email', $validated['email'])->whereIn('status', ['pending', 'approved'])->exists();

        if ($emailAlreadyRegistered) {
            return response()->json([
                'code' => 'ALREADY_REGISTERED',
                'message' => 'You are already registered with us. Please log in or contact support.',
                'errors' => ['email' => ['This email is already registered with us.']],
            ], 422);
        }

        $slugTaken = Institution::where('slug', $slug)->exists()
            || InstitutionApplication::where('slug', $slug)->whereIn('status', ['pending', 'approved'])->exists();

        if ($slugTaken) {
            return response()->json([
                'message' => 'This institution URL slug is already in use or pending review.',
                'errors' => ['slug' => ['This institution URL is already taken.']],
            ], 422);
        }

        // Remains strictly pending until Super Admin reviews & activates 7-day trial
        $application = InstitutionApplication::create([
            ...$validated,
            'slug' => $slug,
            'status' => 'pending',
        ]);

        return response()->json([
            'message' => 'Application submitted successfully! It is now pending Super Admin review. Your 7-day free trial will begin once approved.',
            'data' => [
                'id' => $application->id,
                'slug' => $application->slug,
                'status' => $application->status,
            ],
        ], 201);
    }

    public function submitContact(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'email' => ['required', 'email', 'max:180'],
            'phone' => ['nullable', 'string', 'max:40'],
            'institution_name' => ['nullable', 'string', 'max:180'],
            'requested_plan_slug' => ['nullable', 'string', 'max:100'],
            'subject' => ['required', 'string', 'min:3', 'max:200'],
            'message' => ['required', 'string', 'min:10', 'max:3000'],
        ]);

        $inquiry = ContactInquiry::create([
            ...$validated,
            'status' => 'new',
        ]);

        return response()->json([
            'message' => 'Thank you! Your quote / contact request has been received. Our team will reach out shortly.',
            'data' => ['id' => $inquiry->id],
        ], 201);
    }
}
