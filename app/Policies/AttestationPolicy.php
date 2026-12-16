<?php

namespace App\Policies;

use App\Models\Attestation;
use App\Models\User;

/** Attestations are admin-only (spec §7), on top of the role:admin middleware; state rules live in AttestationService. The exceptions are the *Own abilities: an instructor's own attestation. */
class AttestationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function generate(User $user): bool
    {
        return $user->isAdmin();
    }

    public function exportAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, Attestation $attestation): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, Attestation $attestation): bool
    {
        return $user->isAdmin();
    }

    public function regenerate(User $user, Attestation $attestation): bool
    {
        return $user->isAdmin();
    }

    public function export(User $user, Attestation $attestation): bool
    {
        return $user->isAdmin();
    }

    public function viewOwn(User $user, Attestation $attestation): bool
    {
        return $attestation->application->instructor->user_id === $user->id;
    }

    /** The instructor corrects their own attestation until an admin approves or exports it. */
    public function editOwn(User $user, Attestation $attestation): bool
    {
        return $this->viewOwn($user, $attestation) && ! $attestation->isApproved() && ! $attestation->isExported()
            && $attestation->application->term->isOpen();
    }

    /** The instructor's own attestation, and only once an admin has approved it. */
    public function downloadOwn(User $user, Attestation $attestation): bool
    {
        return $attestation->isApproved() && $this->viewOwn($user, $attestation);
    }

    public function unlock(User $user, Attestation $attestation): bool
    {
        return $user->isAdmin();
    }
}
