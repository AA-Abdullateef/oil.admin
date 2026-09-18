<?php

namespace App\Http\Controllers\API\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\API\Stake\StoreStakeRequest;
use App\Http\Resources\AssetResource;
use App\Http\Resources\StakeResource;
use App\Models\Asset;
use App\Models\Stake;
use App\Services\BalanceService;
use App\Services\StakeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StakeController extends Controller
{
    public function __construct(
        private readonly StakeService $stakeService,
        private readonly BalanceService $balanceService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $stakes = Stake::with('asset')
            ->where('user_id', $request->user()->id)
            ->when($request->status, fn ($q) => $q->where('status', $request->status))
            ->when($request->asset_id, fn ($q) => $q->where('asset_id', $request->asset_id))
            ->latest()
            ->paginate(20);

        return $this->success(
            StakeResource::collection($stakes),
            'Stakes retrieved.',
            200,
            [
                'meta' => [
                    'current_page' => $stakes->currentPage(),
                    'last_page' => $stakes->lastPage(),
                    'total' => $stakes->total(),
                ],
            ]
        );
    }

    public function store(StoreStakeRequest $request): JsonResponse
    {
        $stake = $this->stakeService->request($request->user(), $request->validated());

        return $this->success(new StakeResource($stake), 'Stake requested.', 201);
    }

    public function show(Request $request, Stake $stake): JsonResponse
    {
        abort_if($stake->user_id !== $request->user()->id, 403);

        return $this->success(
            new StakeResource($stake->load('asset')),
            'Stake retrieved.'
        );
    }

    /**
     * The owner can complete their own running stake directly — no admin
     * approval step. See StakeService::complete() for what this does (and
     * does not) touch.
     */
    public function complete(Request $request, Stake $stake): JsonResponse
    {
        abort_if($stake->user_id !== $request->user()->id, 403);

        $stake = $this->stakeService->complete($stake, $request->user());

        return $this->success(new StakeResource($stake->load('asset')), 'Stake completed.');
    }

    /**
     * Everything the frontend needs to render the stake form before the
     * user types an amount: full balance, what's already staked, and
     * what's actually available to stake.
     */
    public function stakeable(Request $request, Asset $asset): JsonResponse
    {
        $balance = $this->balanceService->getBalance($request->user(), $asset);
        $running = $this->balanceService->runningStakes($request->user(), $asset);
        $available = $this->balanceService->available($request->user(), $asset);

        return $this->success([
            'asset' => new AssetResource($asset),
            'balance' => number_format((float) $balance, 8, '.', ''),
            'staked' => number_format((float) $running, 8, '.', ''),
            'available' => number_format((float) $available, 8, '.', ''),
        ], 'Stakeable balance retrieved.');
    }
}
