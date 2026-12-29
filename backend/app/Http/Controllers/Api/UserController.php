<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Master\UserRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class UserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = User::with('branch')->orderByRaw("FIELD(role, 'super_admin', 'central_warehouse', 'branch_cashier')")->orderBy('name');

        if ($request->filled('role')) {
            $query->where('role', $request->role);
        }

        if ($request->filled('branch_id')) {
            $query->where('branch_id', (int) $request->branch_id);
        }

        if ($request->filled('search')) {
            $search = trim($request->search);
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        return response()->json([
            'status' => 'success',
            'data' => $query->get(),
        ]);
    }

    public function store(UserRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role' => $validated['role'],
            'branch_id' => $validated['role'] === 'super_admin' ? ($validated['branch_id'] ?? null) : $validated['branch_id'],
            'phone' => $validated['phone'] ?? null,
            'is_active' => $validated['is_active'] ?? true,
        ]);

        return response()->json([
            'status' => 'success',
            'message' => "Akun karyawan '{$user->name}' berhasil ditambahkan.",
            'data' => $user->load('branch'),
        ], 201);
    }

    public function update(UserRequest $request, User $user): JsonResponse
    {
        $validated = $request->validated();
        $authUser = $request->user();

        if ((int) $authUser->id === (int) $user->id) {
            if (($validated['role'] ?? $user->role) !== 'super_admin' || (isset($validated['is_active']) && ! $validated['is_active'])) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Anda tidak dapat menonaktifkan atau menurunkan role akun Anda sendiri.',
                ], 422);
            }
        }

        $updateData = [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'role' => $validated['role'],
            'branch_id' => $validated['role'] === 'super_admin' ? ($validated['branch_id'] ?? null) : $validated['branch_id'],
            'phone' => $validated['phone'] ?? null,
            'is_active' => $validated['is_active'] ?? $user->is_active,
        ];

        if (! empty($validated['password'])) {
            $updateData['password'] = Hash::make($validated['password']);
        }

        $user->update($updateData);

        return response()->json([
            'status' => 'success',
            'message' => "Data akun '{$user->name}' berhasil diperbarui.",
            'data' => $user->fresh('branch'),
        ]);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        if ((int) $request->user()->id === (int) $user->id) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak dapat menghapus akun yang sedang digunakan.',
            ], 422);
        }

        if (
            $user->sales()->exists()
            || $user->createdTransfers()->exists()
            || $user->receivedTransfers()->exists()
            || $user->stockMovements()->exists()
        ) {
            return response()->json([
                'status' => 'error',
                'message' => 'Karyawan ini sudah memiliki riwayat transaksi atau mutasi. Nonaktifkan status akun jika tidak lagi bertugas.',
            ], 422);
        }

        $user->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Akun karyawan berhasil dihapus.',
        ]);
    }
}
