<?php

declare(strict_types=1);

namespace Src\Catalog\Reviews\Infrastructure\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Src\Catalog\Reviews\Application\UseCases\LeaveReview;
use Src\Catalog\Reviews\Domain\Exceptions\PerfumeNotInVisitException;
use Src\Catalog\Reviews\Domain\ValueObjects\VisitKind;
use Src\Catalog\Reviews\Infrastructure\Http\Requests\StoreReview;
use Src\Catalog\Reviews\Infrastructure\Http\Resources\CustomerReview;

final readonly class CustomerReviewController
{
    public function __construct(private LeaveReview $leaveReview) {}

    /**
     * Review a perfume the customer tried in an attended appointment, once per perfume.
     *
     * @throws ValidationException
     */
    public function storeForAppointment(StoreReview $request, string $cita): JsonResponse
    {
        return $this->store($request, VisitKind::Appointment, $cita);
    }

    /**
     * Review a perfume the customer received in a delivered order, once per perfume.
     *
     * @throws ValidationException
     */
    public function storeForOrder(StoreReview $request, string $pedido): JsonResponse
    {
        return $this->store($request, VisitKind::Order, $pedido);
    }

    /** @throws ValidationException */
    private function store(StoreReview $request, VisitKind $kind, string $visitId): JsonResponse
    {
        try {
            $review = $this->leaveReview->execute($request->toCommand($kind, $visitId));
        } catch (PerfumeNotInVisitException $exception) {
            throw ValidationException::withMessages(['perfume_id' => __($exception->translationKey())]);
        }

        return new CustomerReview($review)->response($request)->setStatusCode(201);
    }
}
