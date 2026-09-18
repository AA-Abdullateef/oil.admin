<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\View\View;

class NotificationController extends Controller
{
    /**
     * Read-only log of every notification dispatched to a user, for
     * admins auditing what the platform has sent. Backed by Laravel's
     * built-in `notifications` table (written by every Notification's
     * ->toDatabase() channel), not a bespoke model — every notification
     * class in the app (deposits, withdrawals, earnings, etc.) already
     * writes rows here via the 'database' channel in its via().
     */
    public function index(Request $request): View
    {
        $notifications = DatabaseNotification::query()
            ->where('notifiable_type', User::class)
            ->when($request->user_id, fn ($query) => $query->where('notifiable_id', $request->user_id))
            ->when($request->type, fn ($query) => $query->where('type', 'like', "%{$request->type}%"))
            ->with('notifiable')
            ->latest()
            ->paginate(20)
            ->withQueryString();

        // Decorate each row with the flat fields the view expects
        // (payload/user_name/user_email) without needing a bespoke
        // resource class for a single read-only log page. ->through()
        // preserves the paginator's page metadata.
        $notifications = $notifications->through(function (DatabaseNotification $notification) {
            $notification->payload = $notification->data;
            $notification->user_name = $notification->notifiable->name ?? 'Unknown user';
            $notification->user_email = $notification->notifiable->email ?? '-';

            return $notification;
        });

        return view('admin.notifications.index', compact('notifications'));
    }
}
