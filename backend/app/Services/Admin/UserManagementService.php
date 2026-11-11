<?php

namespace App\Services\Admin;

use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;

class UserManagementService
{
    public function update(User $user, array $data): User
    {
        if (isset($data['name'])) {
            $user->name = $data['name'];
        }

        if (isset($data['email'])) {
            $user->email = $data['email'];
        }

        if (isset($data['password'])) {
            $user->password = $data['password'];
        }

        if (isset($data['role'])) {
            $user->role = $data['role'];
        }

        if (isset($data['status'])) {
            $user->status = $data['status'];
        }

        $user->save();

        if ($user->status !== 'active') {
            $user->tokens()->delete();
        }

        return $user->refresh();
    }



    public function delete(User $user): void
    {
        // Revoke all tokens belonging to this user
        $user->tokens()->delete();

        // Soft delete the user
        $user->delete();
    }


    public function getAllStudents(): LengthAwarePaginator
    {
        return User::query()
            ->where('role', 'student')
            ->latest()
            ->paginate(15);
    }
}
