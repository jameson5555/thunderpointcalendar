<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\UserRegistrationNotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminUserApprovalController extends Controller
{
    public function __invoke(Request $request, User $user, UserRegistrationNotificationService $notifications): RedirectResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);

        $approved = DB::transaction(function () use ($user, $notifications): bool {
            $updated = User::query()->whereKey($user->id)->pendingApproval()
                ->update(['approved_at' => now()]);

            if ($updated > 0) {
                $notifications->notifyAccountApproved($user);
            }

            return $updated > 0;
        });

        $message = match (true) {
            $approved => '%s is now approved.',
            $user->refresh()->isApproved() => '%s was already approved.',
            default => 'Return the declined request from %s to pending before approving it.',
        };

        return redirect()->route('admin.index')
            ->with('status', sprintf($message, $user->name));
    }

    public function decline(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);

        $declined = User::query()->whereKey($user->id)->pendingApproval()
            ->update(['declined_at' => now()]);

        return redirect()->route('admin.index')->withFragment('account-approvals')
            ->with('status', $declined
                ? sprintf('Declined the account request from %s.', $user->name)
                : sprintf('Only pending requests can be declined. The request from %s has already been reviewed.', $user->name));
    }

    public function reopen(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);

        $reopened = User::query()->whereKey($user->id)
            ->whereNull('approved_at')->whereNotNull('declined_at')
            ->update(['declined_at' => null]);

        return redirect()->route('admin.index')->withFragment('account-approvals')
            ->with('status', $reopened
                ? sprintf('Returned the account request from %s to pending review.', $user->name)
                : sprintf('Only declined requests can be reopened. The request from %s is no longer declined.', $user->name));
    }
}
