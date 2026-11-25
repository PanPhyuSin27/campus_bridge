<?php

namespace App\Services\Admin;

use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class UserManagementService
{
    public function createStudent(array $data): User
    {
        return DB::transaction(function () use ($data): User {
            $student = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'role' => 'student',
                'status' => 'active',
            ]);

            $student->studentProfile()->create([
                'student_number' => $data['student_number'],
            ]);

            return $student->load('studentProfile');
        });
    }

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
            ->with('studentProfile:id,user_id,student_number')
            ->where('role', 'student')
            ->latest()
            ->paginate(15);
    }
}
