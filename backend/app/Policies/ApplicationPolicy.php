<?php

namespace App\Policies;

use App\Models\Application;
use App\Models\User;
use App\Models\AuthorityStaff;

class ApplicationPolicy
{
    /**
     * Determine whether the user can view the model.
     */
    public function view($user, Application $application): bool
    {
        if ($user instanceof AuthorityStaff) {
            // Staff can view if they are the current assignee or if they have a role that allows viewing all (e.g. ADMIN)
            // For now, let's allow if they are the current assignee OR if they are active staff (simplification for "get info" request)
            return $user->is_active;
        }

        // Check if creator
        if ($user->id === $application->created_by) {
            return true;
        }



        // Check if active party (LICENSEE, APPLICANT, INVENTOR, REPRESENTATIVE)
        return $application->parties()
            ->where('user_id', $user->id)
            ->where(function ($q) {
                $q->whereNull('valid_to')->orWhere('valid_to', '>=', now()->toDateString());
            })
            ->exists();
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Application $application): bool
    {
        return $user->id === $application->created_by;
    }

    public function examine($user, Application $application): bool
    {
        if (!$user instanceof AuthorityStaff || !$user->is_active) {
            return false;
        }

        if ($user->role === 'AUTH_ADMIN') {
            return true;
        }

        if ($application->current_assignee_id === null) {
            return in_array($user->role, ['FORMALITY_OFFICER', 'EXAMINER'], true);
        }

        return $user->id === $application->current_assignee_id;
    }
}
