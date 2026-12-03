<?php

declare(strict_types=1);

namespace Src\Credit\Prepaid\Infrastructure\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Src\Credit\Prepaid\Application\UseCases\GetPrepaidStatement;
use Src\Credit\Prepaid\Application\UseCases\TopUpBalance;
use Src\Credit\Prepaid\Infrastructure\Http\Requests\TopUpRequest;
use Src\Credit\Prepaid\Infrastructure\Http\Resources\PrepaidStatementResource;
use Src\Credit\Prepaid\Infrastructure\Http\Resources\TopUpResource;

final readonly class PrepaidController
{
    /**
     * Load cash into the prepaid balance of a cliente.
     *
     * The cliente pays at the register and the cashier loads the amount, finding the cliente by the email of its
     * account. An email that is not an active cliente of the negocio answers 404.
     */
    public function topUp(TopUpRequest $request, TopUpBalance $topUp): JsonResponse
    {
        return new TopUpResource($topUp->execute($request->email(), $request->amount(), now()->toDateTimeImmutable()))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    /** The prepaid balance of the cliente of the token and its latest 20 movements. */
    public function show(GetPrepaidStatement $statement): PrepaidStatementResource
    {
        return new PrepaidStatementResource($statement->execute());
    }
}
