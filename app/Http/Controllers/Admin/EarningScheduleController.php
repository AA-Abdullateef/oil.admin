<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\EarningSchedule;
use App\Services\AuditLogService;
use App\Services\EarningService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EarningScheduleController extends Controller
{
    public function __construct(
        private readonly EarningService $earningService,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function index(): View
    {
        $schedules = EarningSchedule::with(['asset', 'creator'])
            ->latest()
            ->paginate(20);

        return view('admin.earning-schedules.index', compact('schedules'));
    }

    public function create(): View
    {
        $assets = Asset::where('status', Asset::STATUS_ACTIVE)->orderBy('symbol')->get();

        return view('admin.earning-schedules.create', compact('assets'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatedSchedule($request);
        $data['created_by'] = $request->user()->id;
        $data['next_run_at'] = $data['start_date'];

        EarningSchedule::create($data);

        return redirect()->route('admin.earning-schedules.index')->with('success', 'Earning schedule created.');
    }

    public function edit(EarningSchedule $earningSchedule): View
    {
        $assets = Asset::where('status', Asset::STATUS_ACTIVE)->orderBy('symbol')->get();

        return view('admin.earning-schedules.edit', compact('earningSchedule', 'assets'));
    }

    public function update(Request $request, EarningSchedule $earningSchedule): RedirectResponse
    {
        $earningSchedule->update($this->validatedSchedule($request));

        return redirect()->route('admin.earning-schedules.index')->with('success', 'Earning schedule updated.');
    }

    public function destroy(EarningSchedule $earningSchedule): RedirectResponse
    {
        $earningSchedule->delete();

        return redirect()->route('admin.earning-schedules.index')->with('success', 'Earning schedule deleted.');
    }

    public function pause(EarningSchedule $earningSchedule): RedirectResponse
    {
        $earningSchedule->update(['status' => EarningSchedule::STATUS_PAUSED]);

        return back()->with('success', 'Earning schedule paused.');
    }

    public function resume(EarningSchedule $earningSchedule): RedirectResponse
    {
        $earningSchedule->update(['status' => EarningSchedule::STATUS_ACTIVE]);

        return back()->with('success', 'Earning schedule resumed.');
    }

    /**
     * Manually trigger every due earning schedule. Mirrors
     * Admin\AssetController::syncPrices() — same permission-gated,
     * button-triggered pattern, replacing the removed hourly console
     * schedule. Safe to click more than once in a day: EarningSchedule::
     * due() only returns schedules whose next_run_at has passed, and
     * next_run_at is pushed forward on every successful run, so a
     * schedule that already ran today simply won't appear again until
     * its next cycle.
     */
    public function runDue(): RedirectResponse
    {
        $dueCount = EarningSchedule::due()->count();

        if ($dueCount === 0) {
            return back()->with('success', 'No earning schedules are due right now.');
        }

        $summary = $this->earningService->processDueSchedules();

        $this->auditLogService->log('admin_earnings_run', metadata: ['summary' => $summary]);

        $totalEarnings = collect($summary)->sum('earnings_created');

        return back()->with(
            'success',
            "Processed ".count($summary)." schedule(s), {$totalEarnings} earning(s) credited."
        );
    }

    /**
     * Cron-callable variant of runDue() above. Mirrors
     * Admin\AssetController::syncAllPrices() — a GET route hit by the
     * server's crontab rather than a form submission, so it must not
     * depend on session state: no back()/redirect(), just a plain JSON
     * response. Uses the exact same underlying service call and the
     * exact same idempotency guarantee (EarningSchedule::due() plus the
     * unique index on earnings), so hitting this on a tight cron
     * interval (e.g. hourly) is safe — schedules simply won't be due
     * again until their own frequency says so.
     */
    public function runDueCron(): \Illuminate\Http\JsonResponse
    {
        $summary = $this->earningService->processDueSchedules();

        $this->auditLogService->log('cron_earnings_run', metadata: ['summary' => $summary]);

        return response()->json([
            'success' => true,
            'schedules_processed' => count($summary),
            'earnings_created' => collect($summary)->sum('earnings_created'),
            'summary' => $summary,
        ]);
    }

    private function validatedSchedule(Request $request): array
    {
        return $request->validate([
            'asset_id' => ['required', 'uuid', 'exists:assets,id'],
            'percentage' => ['required', 'numeric', 'gt:0', 'max:100'],
            'frequency' => ['required', 'in:daily,weekly,monthly'],
            'start_date' => ['required', 'date'],
            'next_run_at' => ['nullable', 'date'],
            'status' => ['required', 'in:active,paused'],
        ]);
    }
}
