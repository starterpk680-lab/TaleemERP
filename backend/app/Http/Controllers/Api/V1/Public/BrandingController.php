<?php

namespace App\Http\Controllers\Api\V1\Public;

use App\Http\Controllers\Controller;
use App\Services\BrandingService;
use Illuminate\Http\JsonResponse;

class BrandingController extends Controller
{
    public function __construct(private readonly BrandingService $brandingService)
    {
    }

    public function show(): JsonResponse
    {
        return response()->json([
            'data' => $this->brandingService->getCurrent(),
        ]);
    }
}
