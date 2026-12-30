<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Institution;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * "Find your school" for the app's first screen. Public, rate limited, and
 * returns only what is already on a school's sign-in page: name, address
 * slug, city, type and logo.
 */
class SchoolController extends Controller
{
    public function search(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json(['data' => []]);
        }
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';

        $schools = Institution::query()
            ->where('status', Institution::STATUS_ACTIVE)
            ->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('slug', 'like', $like)->orWhere('city', 'like', $like))
            ->orderByRaw('CASE WHEN name LIKE ? THEN 0 ELSE 1 END', [str_replace('%', '', $like).'%'])
            ->orderBy('name')
            ->limit(15)
            ->get();

        return response()->json(['data' => $schools->map(fn (Institution $i) => $this->card($i))->values()]);
    }

    public function show(string $slug): JsonResponse
    {
        $school = Institution::query()->where('slug', $slug)->where('status', Institution::STATUS_ACTIVE)->first();
        abort_if($school === null, 404, 'School not found.');

        return response()->json(['data' => $this->card($school)]);
    }

    /** @return array<string, mixed> */
    private function card(Institution $i): array
    {
        return [
            'slug' => $i->slug,
            'name' => $i->name,
            'type' => $i->type,
            'city' => $i->city,
            'logo_url' => $i->logoUrl(),
        ];
    }
}
