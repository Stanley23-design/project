<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\NavigationAccess;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class UserManagementController extends Controller
{
    public function create(): View
    {
        return view('user-management.create', [
            'pageSections' => NavigationAccess::pageSections(),
            'editablePages' => NavigationAccess::editableTransactionPages(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $allowedKeys = NavigationAccess::allPageKeys();
        $editableKeys = array_keys(NavigationAccess::editableTransactionPages());

        $validated = $request->validate([
            'username' => [
                'required',
                'string',
                'min:3',
                'max:50',
                'alpha_dash',
                Rule::unique('users', 'username'),
            ],
            'password' => ['required', Password::min(6)],
            'page_access' => ['nullable', 'array'],
            'page_access.*' => ['string', Rule::in($allowedKeys)],
            'edit_access' => ['nullable', 'array'],
            'edit_access.*' => ['string', Rule::in($editableKeys)],
        ]);

        $username = strtolower($validated['username']);
        $email = $username.'@pmdpos.local';

        if (User::where('email', $email)->exists()) {
            throw ValidationException::withMessages([
                'username' => 'Username ini tidak bisa dipakai karena email sistemnya sudah digunakan.',
            ]);
        }

        User::create([
            'name' => $username,
            'username' => $username,
            'email' => $email,
            'password' => Hash::make($validated['password']),
            'is_admin' => false,
            'page_access' => array_values(array_unique($validated['page_access'] ?? [])),
            'edit_access' => array_values(array_unique($validated['edit_access'] ?? [])),
        ]);

        return redirect()->route('user_management.index')
            ->with('success', "User {$username} berhasil dibuat.");
    }

    public function index(): View
    {
        $users = User::query()
            ->orderByDesc('is_admin')
            ->orderBy('name')
            ->paginate(15);

        return view('user-management.index', [
            'users' => $users,
            'pageSections' => NavigationAccess::pageSections(),
        ]);
    }

    public function show(User $user): View
    {
        return view('user-management.show', [
            'managedUser' => $user,
            'pageSections' => NavigationAccess::pageSections(),
        ]);
    }

    public function editAccess(User $user): View
    {
        $editablePages = NavigationAccess::editableTransactionPages();

        return view('user-management.edit-access', [
            'managedUser' => $user,
            'editablePages' => $editablePages,
            'selectedEditAccess' => $user->edit_access ?? array_keys($editablePages),
        ]);
    }

    public function updateEditAccess(Request $request, User $user): RedirectResponse
    {
        $editableKeys = array_keys(NavigationAccess::editableTransactionPages());

        $validated = $request->validate([
            'edit_access' => ['nullable', 'array'],
            'edit_access.*' => ['string', Rule::in($editableKeys)],
        ]);

        $user->edit_access = array_values(array_unique($validated['edit_access'] ?? []));
        $user->save();

        return redirect()->route('user_management.index')
            ->with('success', "Izin edit untuk user {$user->username} berhasil diperbarui.");
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ((int) $request->user()->id === (int) $user->id) {
            return back()->with('error', 'Akun yang sedang login tidak bisa dihapus.');
        }

        if ($user->isAdmin()) {
            $hasOtherAdmin = User::query()
                ->where('id', '!=', $user->id)
                ->where('is_admin', true)
                ->exists();

            if (!$hasOtherAdmin) {
                return back()->with('error', 'Admin terakhir tidak bisa dihapus.');
            }
        }

        $username = $user->username ?? $user->name;

        try {
            $user->delete();
        } catch (QueryException) {
            return back()->with('error', "User {$username} tidak bisa dihapus karena sudah terhubung dengan data transaksi.");
        }

        return redirect()->route('user_management.index')
            ->with('success', "User {$username} berhasil dihapus.");
    }
}
