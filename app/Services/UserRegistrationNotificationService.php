<?php

namespace App\Services;

use App\Mail\UserAccountApprovedMail;
use App\Mail\UserRegistrationPendingApprovalMail;
use App\Models\User;

class UserRegistrationNotificationService
{
    public function __construct(private readonly NotificationDeliveryService $delivery) {}

    public function notifyAdminsOfPendingApproval(User $user): void
    {
        $admins = User::query()
            ->where('site_role', 'admin')
            ->whereNotNull('approved_at')
            ->get()
            ->unique('email')
            ->values();

        if ($admins->isEmpty()) {
            return;
        }

        $adminUrl = route('admin.index', absolute: true);
        $registeredAt = optional($user->created_at)->format('M j, Y g:i a') ?? now()->format('M j, Y g:i a');

        foreach ($admins as $admin) {
            $this->delivery->queue($admin->email, new UserRegistrationPendingApprovalMail(
                pendingUserName: $user->name,
                pendingUserEmail: $user->email,
                registeredAt: $registeredAt,
                adminUrl: $adminUrl,
                referral: $user->referral,
            ));
        }
    }

    public function notifyAccountApproved(User $user): void
    {
        $this->delivery->queue($user->email, new UserAccountApprovedMail(route('login')));
    }
}
