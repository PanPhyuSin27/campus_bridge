<?php

namespace App\Services\Admin;

use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;

class UserManagementService
{
    private const STUDENTS_PER_PAGE = 10;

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
        $user->tokens()->delete();
        $user->delete();
    }

   public function getAllStudents(): LengthAwarePaginator
{
    return User::query()
        ->where('role', 'student')
        ->latest()
        ->paginate(
            (int) config('pagination.default_per_page', 15)
        );
}
}
