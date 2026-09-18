<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Stake;
use App\Models\Transaction;
use App\Services\StakeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StakeController extends Controller
{
    public function __construct(private readonly StakeService $stakeService) {}

    public function index(Request $request): View
    {
        $stakes = Stake::with(['user', 'asset'])
            ->when($request->status, fn ($query) => $query->where('status', $request->status))
            ->when($request->search, fn ($query) => $query
                ->where('reference', 'like', "%{$request->search}%")
                ->orWhereHas('user', fn ($user) => $user
                    ->where('name', 'like', "%{$request->search}%")
                    ->orWhere('email', 'like', "%{$request->search}%")))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        $counts = [
            'pending' => Stake::where('status', Transaction::STATUS_PENDING)->count(),
            'processing' => Stake::where('status', Transaction::STATUS_PROCESSING)->count(),
            'completed' => Stake::where('status', Transaction::STATUS_COMPLETED)->count(),
        ];

        return view('admin.stakes.index', compact('stakes', 'counts'));
    }

    public function show(Stake $stake): View
    {
        $stake->load(['user', 'asset', 'completedBy', 'earnings' => fn ($q) => $q->latest()]);

        return view('admin.stakes.show', compact('stake'));
    }

    public function activate(Stake $stake): RedirectResponse
    {
        $this->stakeService->activate($stake, auth()->user());

        return back()->with('success', 'Stake activated and is now earning.');
    }

    /**
     * Admin can complete a running stake directly — no approval flow,
     * no separate "close request" step. Same rule as the user-facing
     * endpoint: completion never writes a ledger row.
     */
    public function complete(Stake $stake): RedirectResponse
    {
        $this->stakeService->complete($stake, auth()->user());

        return back()->with('success', 'Stake completed.');
    }
}
