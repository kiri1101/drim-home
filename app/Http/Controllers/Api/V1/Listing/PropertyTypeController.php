<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Listing;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\PropertyTypeResource;
use App\Models\PropertyType;
use Illuminate\Http\JsonResponse;

class PropertyTypeController extends Controller
{
    /**
     * List all property types.
     */
    public function index(): JsonResponse
    {
        $types = PropertyType::orderBy('name')->get();

        return response()->json([
            'data' => PropertyTypeResource::collection($types),
        ]);
    }
}
