@extends('layouts.admin')
@section('title', 'Notification logs')
@section('breadcrumb')
    System / <strong>Notification logs</strong>
@endsection

@section('topbar-actions')
<form class="flex gap-2 items-center" method="GET">
    <!-- User Lookup Dropdown Filter -->
    <select name="user_id" class="form-select border border-gray-300 rounded px-3 py-1.5 text-sm bg-white" onchange="this.form.submit()">
        <option value="">All Recipients</option>
        @foreach(\App\Models\User::orderBy('name')->get() as $user)
            <option value="{{ $user->id }}" {{ request('user_id') == $user->id ? 'selected' : '' }}>
                {{ $user->name }}
            </option>
        @endforeach
    </select>

    <!-- Specific Notification Class / Type Filter -->
    <div class="search-bar">
        <input type="text" name="type" placeholder="Notification type..." value="{{ request('type') }}">
    </div>
    
    <button type="submit" class="btn btn-ghost">Filter</button>
    @if(request('user_id') || request('type'))
        <a href="{{ route('admin.notifications.index') }}" class="btn btn-ghost">Reset</a>
    @endif
</form>
@endsection

@section('content')
<div class="container-fluid px-4 py-4">
    
    <!-- Header Block -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-0 text-gray-800 fw-bold">Notification Logs</h1>
            <p class="text-muted mb-0 small">Monitor and audit all real-time alerts dispatched to users across the platform.</p>
        </div>
    </div>

    <!-- Main Content Card -->
    <div class="card shadow-sm border-0 rounded-3">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" style="min-width: 900px;">
                    <thead class="table-light text-uppercase fs-7 text-mutedls-wider">
                        <tr>
                            <th class="ps-4" style="width: 15%;">Sent At</th>
                            <th style="width: 20%;">Recipient</th>
                            <th style="width: 20%;">Title / Category</th>
                            <th style="width: 30%;">Message Body</th>
                            <th class="text-center" style="width: 15%;">User Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($notifications as $notification)
                            <tr>
                                <!-- Timestamp -->
                                <td class="ps-4 text-secondary small">
                                    {{ \Carbon\Carbon::parse($notification->created_at)->format('Y-m-d H:i:s') }}
                                </td>
                                
                                <!-- User Recipient Information -->
                               <td>
                                    <div class="fw-semibold text-dark">{{ $notification->user_name }}</div>
                                    <div class="text-muted small text-truncate" style="max-width: 180px;">{{ $notification->user_email }}</div>
                                </td>
                                
                                <!-- Title, Category & Severity Badging -->
                                <td>
                                    <div class="fw-bold text-dark mb-1">{{ $notification->payload['title'] ?? 'System Alert' }}</div>
                                    <div class="d-flex gap-1 align-items-center">
                                        <span class="badge bg-secondary text-capitalize px-2 py-1 small" style="font-size: 0.75rem;">
                                            {{ $notification->payload['category'] ?? 'general' }}
                                        </span>
                                        
                                        @php
                                            $severity = $notification->payload['severity'] ?? 'info';
                                            $badgeClass = match($severity) {
                                                'success' => 'bg-success-subtle text-success border border-success-subtle',
                                                'warning' => 'bg-warning-subtle text-warning-dark border border-warning-subtle',
                                                'danger', 'error' => 'bg-danger-subtle text-danger border border-danger-subtle',
                                                default => 'bg-info-subtle text-info-dark border border-info-subtle'
                                            };
                                        @endphp
                                        <span class="badge {{ $badgeClass }} text-uppercase px-2 py-1" style="font-size: 0.7rem; font-weight: 700;">
                                            {{ $severity }}
                                        </span>
                                    </div>
                                </td>
                                
                                <!-- Alert Content / Details -->
                                <td class="text-secondary small">
                                    <div class="mb-1 text-wrap" style="max-height: 60px; overflow-y: auto;">
                                        {{ $notification->payload['body'] ?? 'No body content provided.' }}
                                    </div>
                                    @if(!empty($notification->payload['reference']))
                                        <span class="font-monospace text-muted px-1 bg-light rounded" style="font-size: 0.8rem;">
                                            Ref: {{ $notification->payload['reference'] }}
                                        </span>
                                    @endif
                                </td>
                                
                                <!-- Read/Unread State -->
                                <td class="text-center pe-4">
                                    @if($notification->read_at)
                                        <span class="badge rounded-pill bg-success text-white px-3 py-1.5 small d-inline-flex align-items-center gap-1">
                                            <svg xmlns="http://w3.org" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                            Read
                                        </span>
                                        <div class="text-muted mt-1" style="font-size: 0.7rem;">
                                            {{ \Carbon\Carbon::parse($notification->read_at)->diffForHumans() }}
                                        </div>
                                    @else
                                        <span class="badge rounded-pill bg-warning text-dark px-3 py-1.5 small d-inline-flex align-items-center gap-1 fw-semibold">
                                            <svg xmlns="http://w3.org" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                                            Unread
                                        </span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="text-center py-5 text-muted">
                                    <div class="mb-2 fs-4">🔔</div>
                                    <p class="mb-0 small">No notifications have been dispatched on the platform yet.</p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <!-- Pagination Tray Footprint -->
            @if($notifications->hasPages())
                <div class="d-flex justify-content-between align-items-center px-4 py-3 border-top bg-light rounded-bottom-3">
                    <div class="text-muted small">
                        Showing {{ $notifications->firstItem() }} to {{ $notifications->lastItem() }} of {{ $notifications->total() }} logs
                    </div>
                    <div>
                        {{ $notifications->links() }}
                    </div>
                </div>
            @endif

        </div>
    </div>
</div>

<style>
    /* Clean fallback coloring utility for modern subtle bootstrap badges */
    .bg-success-subtle { background-color: #d1e7dd; color: #0f5132; }
    .bg-warning-subtle { background-color: #fff3cd; color: #664d03; }
    .bg-danger-subtle { background-color: #f8d7da; color: #842029; }
    .bg-info-subtle { background-color: #cff4fc; color: #087990; }
    .fs-7 { font-size: 0.8rem; }
    .ls-wider { letter-spacing: 0.05em; }
</style>
@endsection
