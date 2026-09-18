@extends('layouts.admin')
@section('title', 'Stake detail')
@section('breadcrumb')
    <a href="{{ route('admin.stakes.index') }}" style="color:var(--text-muted);text-decoration:none;">Stakes</a>
     / <strong>{{ $stake->reference }}</strong>
@endsection

@section('content')
<div class="grid-2" style="align-items:start;">
    <div class="card">
        <div class="card-header"><span class="card-title">Stake details</span><span class="badge badge-{{ $stake->status }}">{{ $stake->status }}</span></div>
        <div class="card-body">
            <div class="detail-grid">
                <div class="detail-item"><div class="detail-item-label">Reference</div><div class="detail-item-value mono">{{ $stake->reference }}</div></div>
                <div class="detail-item"><div class="detail-item-label">Asset</div><div class="detail-item-value">{{ $stake->asset->symbol }}</div></div>
                <div class="detail-item"><div class="detail-item-label">Quantity staked</div><div class="detail-item-value lg">{{ number_format($stake->quantity, 8) }}</div></div>
                <div class="detail-item"><div class="detail-item-label">Total earned</div><div class="detail-item-value lg">{{ number_format($stake->total_earned, 8) }}</div></div>
                <div class="detail-item"><div class="detail-item-label">Requested</div><div class="detail-item-value mono">{{ $stake->created_at->format('M d, Y H:i') }}</div></div>
                @if($stake->activated_at)
                    <div class="detail-item"><div class="detail-item-label">Processed</div><div class="detail-item-value mono">{{ $stake->activated_at->format('M d, Y H:i') }}</div></div>
                @endif
                @if($stake->completed_at)
                    <div class="detail-item"><div class="detail-item-label">Completed</div><div class="detail-item-value mono">{{ $stake->completed_at->format('M d, Y H:i') }}</div></div>
                    <div class="detail-item"><div class="detail-item-label">Completed by</div><div class="detail-item-value">{{ $stake->completedBy?->name ?? '-' }}{{ $stake->completed_by === $stake->user_id ? ' (user)' : ' (admin)' }}</div></div>
                @endif
            </div>
            @if(in_array($stake->status, ['pending', 'processing']))
                <div class="divider"></div>
                <div class="flex gap-2">
                    @if($stake->status === 'pending')
                        <form method="POST" action="{{ route('admin.stakes.activate', $stake) }}"><button class="btn btn-success">Process stake</button>@csrf</form>
                    @endif
                    <form method="POST" action="{{ route('admin.stakes.complete', $stake) }}" onsubmit="return confirm('Complete this stake? The user will regain full access to these units and earnings will stop.');">
                        @csrf<button class="btn btn-danger">Complete stake</button>
                    </form>
                </div>
            @endif
        </div>
    </div>
    <div class="card">
        <div class="card-header"><span class="card-title">User</span></div>
        <div class="card-body">
            <div class="detail-grid">
                <div class="detail-item"><div class="detail-item-label">Name</div><div class="detail-item-value">{{ $stake->user->name }}</div></div>
                <div class="detail-item"><div class="detail-item-label">Email</div><div class="detail-item-value">{{ $stake->user->email }}</div></div>
            </div>
            <div class="divider"></div>
            <a href="{{ route('admin.users.show', $stake->user) }}" class="btn btn-ghost btn-sm">View user profile</a>
        </div>
    </div>
    <div class="card" style="grid-column: 1 / -1;">
        <div class="card-header"><span class="card-title">Earnings from this stake</span></div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Date</th><th>Schedule</th><th>Amount</th><th>Status</th></tr></thead>
                <tbody>
                @forelse($stake->earnings as $earning)
                    <tr>
                        <td class="td-mono">{{ $earning->earned_on?->format('M d, Y') ?? $earning->created_at->format('M d, Y') }}</td>
                        <td class="td-mono">{{ $earning->schedule_id }}</td>
                        <td class="td-mono">{{ number_format($earning->amount, 8) }} {{ $stake->asset->symbol }}</td>
                        <td><span class="badge badge-{{ $earning->status }}">{{ $earning->status }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="td-muted" style="text-align:center;padding:24px;">No earnings yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
