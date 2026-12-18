<?php

namespace App\Policies\Course;

use App\Models\Course\AcademicTerm;
use App\Models\User;

/**
 * Academic terms belong to the instructor who entered them; admins can change any. Shared terms can be picked by
 * other instructors but not changed by them.
 */
class AcademicTermPolicy
{
    public function view(User $user, AcademicTerm $term): bool
    {
        return $this->update($user, $term) || $term->is_shared;
    }

    public function update(User $user, AcademicTerm $term): bool
    {
        return $term->isOwnedBy($user) || $user->isAdmin();
    }

    public function delete(User $user, AcademicTerm $term): bool
    {
        return $this->update($user, $term);
    }
}
