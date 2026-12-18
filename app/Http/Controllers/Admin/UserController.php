<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index()
    {
        return view('admin.pengguna.index', ['users' => User::with('services')->orderBy('role')->orderBy('name')->get()]);
    }

    public function create()
    {
        return view('admin.pengguna.form', ['user' => null, 'services' => $this->services()]);
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->rules(null), $this->messages());
        $user = User::create([
            'name' => trim($data['name']), 'username' => strtolower(trim($data['username'])),
            'position' => isset($data['position']) ? trim($data['position']) ?: null : null,
            'role' => $data['role'], 'is_active' => $request->boolean('is_active', true),
            'password' => Hash::make($data['password']),
        ]);
        $this->syncServices($user, $request);

        return redirect()->route('admin.pengguna.index')->with('info', 'Pengguna ' . $user->username . ' dibuat.');
    }

    public function edit(User $user)
    {
        return view('admin.pengguna.form', ['user' => $user, 'services' => $this->services()]);
    }

    public function update(Request $request, User $user)
    {
        $data = $request->validate($this->rules($user), $this->messages());
        $self = $request->user()->id === $user->id;
        $active = $request->boolean('is_active');

        if ($self && (!$active || $data['role'] !== User::ROLE_ADMIN)) {
            return back()->withInput()->with('galat', 'Anda tidak bisa menonaktifkan atau menurunkan peran akun Anda sendiri.');
        }

        $user->fill([
            'name' => trim($data['name']), 'username' => strtolower(trim($data['username'])),
            'position' => isset($data['position']) ? trim($data['position']) ?: null : null,
            'role' => $data['role'], 'is_active' => $active,
        ]);
        if (!empty($data['password'])) {
            $user->password = Hash::make($data['password']);
        }
        $user->save();
        $this->syncServices($user, $request);

        return redirect()->route('admin.pengguna.index')->with('info', 'Pengguna ' . $user->username . ' disimpan.');
    }

    protected function rules($user)
    {
        return [
            'name' => 'required|string|max:100',
            'username' => ['required', 'regex:/^[A-Za-z0-9._-]{3,50}$/', Rule::unique('users', 'username')->ignore($user ? $user->id : null)],
            'position' => 'nullable|string|max:100',
            'role' => ['required', Rule::in([User::ROLE_ADMIN, User::ROLE_OPERATOR, User::ROLE_PIMPINAN, User::ROLE_KEPALA_MPP])],
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:8', 'max:100'],
        ];
    }

    protected function messages()
    {
        return [
            'name.required' => 'Nama wajib diisi.',
            'username.required' => 'Nama pengguna wajib diisi.',
            'username.regex' => 'Nama pengguna 3-50 karakter: huruf, angka, titik, garis bawah, atau strip.',
            'username.unique' => 'Nama pengguna ini sudah dipakai.',
            'password.required' => 'Kata sandi wajib diisi untuk pengguna baru.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
        ];
    }

    /** Hanya operator dan pimpinan memakai penugasan layanan; peran lain melihat semua atau tidak butuh. */
    protected function syncServices(User $user, Request $request)
    {
        $ids = in_array($user->role, [User::ROLE_OPERATOR, User::ROLE_PIMPINAN], true)
            ? Service::whereIn('id', (array) $request->input('services', []))->pluck('id')->all()
            : [];
        $user->services()->sync($ids);
    }

    protected function services()
    {
        return Service::orderBy('sort_order')->orderBy('code')->get();
    }
}
