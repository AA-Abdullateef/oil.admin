@extends('layouts.admin')
@section('title', 'Stakes')
@section('breadcrumb')
    Finance / <strong>Stakes</strong>
@endsection

@section('topbar-actions')
<form class="flex gap-2 items-center" method="GET">
    <div class="search-bar">
        <input type="text" name="search" placeholder="Reference or user..." value="{{ request('search') }}">
    </div>
    <select name="status" class="form-control" style="width:auto;padding:8px 12px;" onchange="this.form.submit()">
        <option value="">All</option>
        <option value="pending" {{ request('status') === 'pending' ? 'selected' : '' }}>Pending ({{ $counts['pending'] }})</option>
        <option value="processing" {{ request('status') === 'processing' ? 'selected' : '' }}>Processing ({{ $counts['processing'] }})</option>
        <option value="completed" {{ request('status') === 'completed' ? 'selected' : '' }}>Completed ({{ $counts['completed'] }})</option>
    </select>
</form>
@endsection

@section('content')
<div class="card">
    <div class="table-wrap">
        <table>
            <thead><tr><th>S/N</th><th>User</th><th>Reference</th><th>Asset</th><th>Quantity</th><th>Status</th><th>Processed</th><th>Actions</th></tr></thead>
            <tbody>
            @forelse($stakes as $stake)
            <tr>
                <td class="td-mono">{{ $stakes->firstItem() + $loop->index }}</td>
                <td><div>{{ $stake->user->name }}</div><div class="td-muted">{{ $stake->user->email }}</div></td>
                <td class="td-mono">{{ $stake->reference }}</td>
                <td class="td-mono">{{ $stake->asset->symbol }}</td>
                <td class="td-mono">{{ number_format($stake->quantity, 8) }}</td>
                <td><span class="badge badge-{{ $stake->status }}">{{ $stake->status }}</span></td>
                <td class="td-muted">{{ $stake->activated_at?->format('M d, Y H:i') ?? '-' }}</td>
                <td>
                    <div class="flex gap-2">
                        <a href="{{ route('admin.stakes.show', $stake) }}" class="btn btn-ghost btn-sm">View</a>
                        @if($stake->status === 'pending')
                            <form method="POST" action="{{ route('admin.stakes.activate', $stake) }}">@csrf<button class="btn btn-success btn-sm">Process</button></form>
                        @endif
                        @if(in_array($stake->status, ['pending', 'processing']))
                            <form method="POST" action="{{ route('admin.stakes.complete', $stake) }}" onsubmit="return confirm('Complete this stake? The user will regain full access to these units and earnings will stop.');">
                                @csrf<button class="btn btn-danger btn-sm">Complete</button>
                            </form>
                        @endif
                    </div>
                </td>
            </tr>
            @empty
            <tr><td colspan="8" class="td-muted" style="text-align:center;padding:32px;">No stakes found.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if($stakes->hasPages())<div style="padding:0 16px 12px;">{{ $stakes->links('admin.partials.pagination') }}</div>@endif
</div>
@endsection
