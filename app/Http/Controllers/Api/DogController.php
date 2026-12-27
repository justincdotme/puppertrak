<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreDogRequest;
use App\Http\Requests\UpdateDogRequest;
use App\Http\Resources\DogResource;
use App\Models\Dog;
use App\Models\DogTrackingPause;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

/**
 * Manages dog profiles, including archiving and hiding.
 */
final class DogController extends Controller
{
    /**
     * @param Request $request
     *
     * @return AnonymousResourceCollection
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        if ($request->boolean('archived')) {
            $query = Dog::archived();
        } else {
            $query = Dog::active();

            if (! $request->boolean('include_hidden')) {
                $query->visible();
            }
        }

        return DogResource::collection(
            $query->with(['feedingPlans.food', 'dogSupplements.supplement', 'dogSupplements.timeSlots', 'dogSupplements.schedules', 'feedTimeSlots', 'trackingPauses', 'weights', 'vaccinations.vaccine', 'vetLinks.vet'])->get(),
        );
    }

    /**
     * @param StoreDogRequest $request
     *
     * @return JsonResponse
     */
    public function store(StoreDogRequest $request): JsonResponse
    {
        $dog = DB::transaction(fn (): Dog => Dog::create($request->validated()));

        return (new DogResource($dog))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * @param Dog $dog
     *
     * @return DogResource
     */
    public function show(Dog $dog): DogResource
    {
        $dog->load(['feedingPlans.food', 'dogSupplements.supplement', 'dogSupplements.timeSlots', 'dogSupplements.schedules', 'feedTimeSlots', 'trackingPauses', 'weights', 'vaccinations.vaccine', 'vetLinks.vet']);

        return new DogResource($dog);
    }

    /**
     * @param UpdateDogRequest $request
     * @param Dog              $dog
     *
     * @return DogResource
     */
    public function update(UpdateDogRequest $request, Dog $dog): DogResource
    {
        DB::transaction(fn (): bool => $dog->update($request->validated()));

        return new DogResource($dog);
    }

    /**
     * @param Dog $dog
     *
     * @return DogResource
     */
    public function archive(Dog $dog): DogResource
    {
        $dog->pauseTracking(DogTrackingPause::KIND_ARCHIVED);

        return new DogResource($dog);
    }

    /**
     * @param Dog $dog
     *
     * @return DogResource
     */
    public function unarchive(Dog $dog): DogResource
    {
        $dog->resumeTracking(DogTrackingPause::KIND_ARCHIVED);

        return new DogResource($dog);
    }

    /**
     * @param Dog $dog
     *
     * @return DogResource
     */
    public function hide(Dog $dog): DogResource
    {
        $dog->pauseTracking(DogTrackingPause::KIND_HIDDEN);

        return new DogResource($dog);
    }

    /**
     * @param Dog $dog
     *
     * @return DogResource
     */
    public function unhide(Dog $dog): DogResource
    {
        $dog->resumeTracking(DogTrackingPause::KIND_HIDDEN);

        return new DogResource($dog);
    }
}
