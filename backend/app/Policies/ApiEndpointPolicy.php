<?php

namespace App\Policies;

use App\Models\ApiEndpoint;
use App\Models\User;

class ApiEndpointPolicy
{
    public function view(User $user, ApiEndpoint $endpoint): bool
    {
        return $user->isAdmin() || $endpoint->project->user_id === $user->id;
    }

    public function update(User $user, ApiEndpoint $endpoint): bool
    {
        return $this->view($user, $endpoint);
    }

    public function delete(User $user, ApiEndpoint $endpoint): bool
    {
        return $this->view($user, $endpoint);
    }
}
