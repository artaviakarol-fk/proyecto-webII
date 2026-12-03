<?php

declare(strict_types=1);

namespace Src\Inventory\Waitlist\Infrastructure\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Src\Inventory\Waitlist\Application\UseCases\JoinWaitlist;
use Src\Inventory\Waitlist\Application\UseCases\LeaveWaitlist;
use Src\Inventory\Waitlist\Application\UseCases\ListMyWaitlist;
use Src\Inventory\Waitlist\Infrastructure\Http\Requests\JoinWaitlistRequest;
use Src\Inventory\Waitlist\Infrastructure\Http\Resources\WaitlistEntryResource;

final readonly class WaitlistController
{
    /**
     * The lines the cliente is in, with its position or its offer.
     */
    public function index(ListMyWaitlist $list): AnonymousResourceCollection
    {
        return WaitlistEntryResource::collection($list->execute());
    }

    /**
     * Join the line of a sold-out product.
     *
     * A product that still has units answers 409 (it is reserved directly), and so does a second place in the same
     * line. When units arrive, the first one in line gets them held as a reserva for 15 minutes; if it does not pay,
     * they go to the next one.
     */
    public function store(JoinWaitlistRequest $request, JoinWaitlist $join): JsonResponse
    {
        return new WaitlistEntryResource($join->execute($request->productId(), $request->quantity()))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    /** Leave a line; if the cliente had an offer, its units go at once to the next one. */
    public function destroy(string $lugar, LeaveWaitlist $leave): Response
    {
        $leave->execute(mb_strtolower($lugar), now()->toDateTimeImmutable());

        return response()->noContent();
    }
}
