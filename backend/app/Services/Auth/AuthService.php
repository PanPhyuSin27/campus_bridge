<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;


class AuthService
{
    public function register(array $data): array
    {
        return DB::transaction(function () use ($data) {

            // 1. Create User
            $user = User::create([

                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'role' => $data['role'] ?? 'student',
                'status' => 'active',
            ]);

            // 2. Create Student Profile
            if ($user->role === 'student') {

                $user->studentProfile()->create([
                    'student_number' => $data['student_number'],
                    'bio' => null,
                    'avatar_cloudinary_public_id' => null,
                    'avatar_cloudinary_asset_id' => null,
                ]);
            }

            return [
                'user' => $user,
            ];
        });

    }

    public function login(array $data): array
    {
        $user = User::where('email', $data['email'])->first();

        if (!$user || !Hash::check($data['password'], $user->password)) {
            throw new AuthorizationException("Invalid Crendentail");
        }
        if ($user->status  !== 'active') {
            throw new AuthorizationException("Your Account is not active");
        }
        $token = $user->createToken('auth-token')->plainTextToken;
        $token = $user->createToken('auth-token')->plainTextToken;

        return [
            'user' => $user,
            'token' => $token,
        ];
    }
}

