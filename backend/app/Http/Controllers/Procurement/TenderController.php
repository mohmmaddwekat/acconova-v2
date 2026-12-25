<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Operations\CommercialOperationsController;
use App\Http\Requests\Procurement\AwardTenderRequest;
use App\Http\Requests\Procurement\ConfigureTenderPolicyRequest;
use App\Http\Requests\Procurement\ConvertTenderRequest;
use App\Http\Requests\Procurement\DownloadTenderOfferRequest;
use App\Http\Requests\Procurement\InviteTenderSupplierRequest;
use App\Http\Requests\Procurement\ManageTenderRequest;
use App\Http\Requests\Procurement\PublishTenderRequest;
use App\Http\Requests\Procurement\SaveTenderRequest;
use App\Http\Requests\Procurement\ScoreTenderOfferRequest;
use App\Http\Requests\Procurement\SubmitTenderRequest;
use App\Http\Requests\Procurement\TenderPermissionRequest;
use App\Http\Requests\Procurement\ViewTenderPolicyRequest;
use App\Services\AI\AiGateway;
use App\Services\Billing\AiCreditService;
use App\Services\Finance\FinanceNumberService;
use App\Services\Procurement\Tenders\TenderLifecycle;
use App\Services\Procurement\Tenders\TenderListing;
use App\Services\Procurement\Tenders\TenderOffers;
use App\Services\Procurement\Tenders\TenderReviews;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class TenderController extends Controller
{
    public function __construct(private readonly TenderLifecycle $tenders) {}

    public function page(TenderPermissionRequest $request): Response
    {
        return Inertia::render('Procurement/Tenders');
    }

    public function index(Request $request, TenderListing $listing): JsonResponse
    {
        return $listing->index($request);
    }

    public function budgetReview(Request $request, string $tender, TenderReviews $reviews): JsonResponse
    {
        return $reviews->budgetReview($request, $tender);
    }

    public function aiReview(Request $request, string $tender, AiGateway $gateway, AiCreditService $credits, TenderReviews $reviews): JsonResponse
    {
        return $reviews->aiReview($request, $tender, $gateway, $credits);
    }

    public function store(SaveTenderRequest $request, FinanceNumberService $numbers): JsonResponse
    {
        return $this->tenders->store($request, $request->validated(), $numbers);
    }

    public function update(SaveTenderRequest $request, string $tender): JsonResponse
    {
        return $this->tenders->update($request, $tender, $request->validated());
    }

    public function publish(PublishTenderRequest $request, string $tender): JsonResponse
    {
        return $this->tenders->publish($request, $tender, $request->validated('reason'));
    }

    public function close(ManageTenderRequest $request, string $tender): JsonResponse
    {
        return $this->tenders->close($request, $tender);
    }

    public function cancel(ManageTenderRequest $request, string $tender): JsonResponse
    {
        return $this->tenders->cancel($request, $tender);
    }

    public function invite(InviteTenderSupplierRequest $request, string $tender): JsonResponse
    {
        return $this->tenders->invite($request, $tender, $request->validated());
    }

    /**
     * The supplier-facing page opened from an invitation link.
     */
    public function portal(string $token, TenderOffers $offers): HttpResponse
    {
        [$tender, $invitation] = $offers->portalRecords($token);
        abort_unless($tender->status === 'open', 404);

        return Inertia::render('Procurement/SupplierTender', [
            'tender' => [
                'number' => $tender->number, 'type' => $tender->type, 'title' => $tender->title,
                'requirements' => $tender->requirements, 'currency' => $tender->currency,
                'deadline' => $tender->deadline, 'items' => array_map(fn (array $item): array => [
                    'description' => $item['description'], 'quantity' => $item['quantity'],
                ], json_decode($tender->items, true)),
            ],
            'documents' => $tender->deadline >= today()->toDateString()
                ? TenderDocumentController::shared((int) $tender->organization_id, (int) $tender->id)->orderBy('id')->get(['id', 'name', 'size'])->map(fn ($document) => [
                    'id' => $document->id, 'name' => $document->name, 'size' => $document->size,
                    'url' => route('supplier-tender.document', ['token' => $token, 'document' => $document->id], false),
                ]) : [],
            'submitted' => $invitation->submitted_at !== null,
            'accepting' => $tender->deadline >= today()->toDateString() && $invitation->submitted_at === null,
            'submitUrl' => route('supplier-tender.submit', ['token' => $token], false),
        ])->toResponse(request())->withHeaders(['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer']);
    }

    public function supplierDocument(string $token, int $document, TenderOffers $offers): HttpResponse
    {
        [$tender] = $offers->portalRecords($token);
        abort_unless($tender->status === 'open' && $tender->deadline >= today()->toDateString(), 404);

        return TenderDocumentController::file(TenderDocumentController::shared((int) $tender->organization_id, (int) $tender->id)->where('id', $document)->first());
    }

    public function submit(SubmitTenderRequest $request, string $token, TenderOffers $offers): JsonResponse
    {
        [$candidate] = $offers->portalRecords($token);
        $request->validated();

        return $this->tenders->submit($request, $token, $candidate);
    }

    public function downloadOfferAttachment(DownloadTenderOfferRequest $request, string $tender, int $invitation): HttpResponse
    {
        return $this->tenders->downloadOfferAttachment($request, $tender, $invitation);
    }

    public function recordOffer(ManageTenderRequest $request, string $tender, string $invitation): JsonResponse
    {
        return $this->tenders->recordOffer($request, $tender, $invitation);
    }

    public function score(ScoreTenderOfferRequest $request, string $tender, string $invitation): JsonResponse
    {
        return $this->tenders->score($request, $tender, $invitation, $request->validated());
    }

    public function award(AwardTenderRequest $request, string $tender): JsonResponse
    {
        return $this->tenders->award($request, $tender, $request->validated());
    }

    public function convert(ConvertTenderRequest $request, string $tender, CommercialOperationsController $operations): JsonResponse
    {
        return $this->tenders->convert($request, $tender, $operations);
    }

    public function review(Request $request, string $tender, int $approval, TenderReviews $reviews): JsonResponse
    {
        return $reviews->review($request, $tender, $approval);
    }

    public function configurePolicy(ConfigureTenderPolicyRequest $request): JsonResponse
    {
        return $this->tenders->configurePolicy($request, $request->validated());
    }

    public function policyHistory(ViewTenderPolicyRequest $request): JsonResponse
    {
        return $this->tenders->policyHistory();
    }

    public function approvalHistory(TenderPermissionRequest $request, string $tender): JsonResponse
    {
        return $this->tenders->approvalHistory($tender);
    }
}
