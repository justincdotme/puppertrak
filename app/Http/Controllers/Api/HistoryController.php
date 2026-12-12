<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\HistoryRequest;
use App\Models\Dog;
use App\Services\HistoryService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;

/**
 * Serves day-by-day history for all dogs or for one.
 */
final class HistoryController extends Controller
{
    /**
     * @param HistoryRequest $request
     * @param HistoryService $history
     *
     * @return JsonResponse
     */
    public function index(HistoryRequest $request, HistoryService $history): JsonResponse
    {
        $dogs = Dog::visible()
            ->when($request->filled('dog'), fn (Builder $query) => $query->whereKey($request->integer('dog')))
            ->orderBy('name')
            ->get();

        return response()->json(['data' => $history->forDogs($dogs, $request->firstDay(), $request->lastDay())]);
    }

    /**
     * @param HistoryRequest $request
     * @param HistoryService $history
     * @param Dog            $dog
     *
     * @return JsonResponse
     */
    public function show(HistoryRequest $request, HistoryService $history, Dog $dog): JsonResponse
    {
        return response()->json([
            'data' => $history->forDogs(new Collection([$dog]), $request->firstDay(), $request->lastDay()),
        ]);
    }
}
