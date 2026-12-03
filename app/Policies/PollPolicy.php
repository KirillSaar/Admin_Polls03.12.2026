<?php

namespace App\Policies;

use App\Models\Poll;
use App\Models\User;

class PollPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Poll $poll): bool
    {
        return true;
    }

    public function export(User $user, Poll $poll): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, Poll $poll): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, Poll $poll): bool
    {
        return $user->isAdmin();
    }

    public function copy(User $user, Poll $poll): bool
    {
        return $user->isAdmin();
    }

    public function changeStatus(User $user, Poll $poll): bool
    {
        return $user->isAdmin();
    }

    public function manageLinks(User $user, Poll $poll): bool
    {
        return $user->isAdmin();
    }

    public function moderateResponses(User $user, Poll $poll): bool
    {
        return $user->isAdmin();
    }
}
