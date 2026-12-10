<?php

namespace App\Http\Controllers\Driippreneur\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class DriippreneurRegisterController extends Controller
{
    /**
     * Show the registration form.
     */
    public function create()
    {
        $salesUsers = User::where('role', User::ROLE_SALES)
                          ->where('is_active', true)
                          ->whereNotNull('sales_code')
                          ->get(['sales_code', 'name']);

        return view('driippreneur.auth.register', compact('salesUsers'));
    }

    /**
     * Handle registration request.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users'],
            'phone' => ['required', 'string', 'max:20'],
            'password' => ['required', 'confirmed', Password::min(8)],
            'sales_code' => ['nullable', 'string', 'max:255'],
        ], [
            'name.required' => 'Nama lengkap wajib diisi.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email sudah terdaftar.',
            'phone.required' => 'Nomor HP wajib diisi.',
            'password.required' => 'Password wajib diisi.',
            'password.confirmed' => 'Konfirmasi password tidak cocok.',
            'password.min' => 'Password minimal 8 karakter.',
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'],
            'password' => Hash::make($validated['password']),
            'role' => User::ROLE_DRIIPPRENEUR,
            'sales_code' => $validated['sales_code'] ?? null,
        ]);

        Auth::login($user);

        return redirect()->route('driippreneur.dashboard')
            ->with('success', 'Selamat! Akun DRiiPPreneur Anda berhasil dibuat.');
    }
}

