<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Services\QueueHealthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class QueueHealthController extends Controller
{
    public function show(Request $request, QueueHealthService $service): JsonResponse
    {
        if (! $request->user()?->isPlatformAdmin()) {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        return response()->json(['data' => $service->check()]);
    }
}
