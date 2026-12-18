<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use Notifiable;

    const ROLE_ADMIN = 'admin';
    const ROLE_OPERATOR = 'operator';
    const ROLE_PIMPINAN = 'pimpinan';
    const ROLE_KEPALA_MPP = 'kepala_mpp';

    protected $fillable = [
        'name',
        'username',
        'password',
        'position',
        'role',
        'is_active',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * Layanan yang ditugaskan (operator) atau dipantau laporannya (pimpinan).
     * Admin dan kepala_mpp melihat semua layanan tanpa baris pivot.
     */
    public function services()
    {
        return $this->belongsToMany(Service::class, 'user_services')->withTimestamps();
    }

    public function counterSessions()
    {
        return $this->hasMany(CounterSession::class);
    }

    public function isAdmin()
    {
        return $this->role === self::ROLE_ADMIN;
    }

    public function isOperator()
    {
        return $this->role === self::ROLE_OPERATOR;
    }

    public function isPimpinan()
    {
        return $this->role === self::ROLE_PIMPINAN;
    }

    public function isKepalaMpp()
    {
        return $this->role === self::ROLE_KEPALA_MPP;
    }

    /** Nama rute halaman awal setelah masuk, menurut peran. */
    public function homeRoute()
    {
        switch ($this->role) {
            case self::ROLE_ADMIN:
                return 'admin.monitor';
            case self::ROLE_OPERATOR:
                return 'operator.dashboard';
            default:
                return 'laporan.index';
        }
    }

    public function roleLabel()
    {
        $labels = [
            self::ROLE_ADMIN => 'Admin',
            self::ROLE_OPERATOR => 'Petugas loket',
            self::ROLE_PIMPINAN => 'Pimpinan loket',
            self::ROLE_KEPALA_MPP => 'Kepala MPP',
        ];

        return isset($labels[$this->role]) ? $labels[$this->role] : $this->role;
    }

    /** Apakah layanan ini ada di daftar penugasan (user_services) pengguna. */
    public function isAssignedTo($service)
    {
        $id = $service instanceof Service ? $service->id : $service;

        return $this->services()->where('services.id', $id)->exists();
    }

    /** Peran yang melihat semua layanan tanpa penugasan. */
    public function seesAllServices()
    {
        return $this->isAdmin() || $this->isKepalaMpp();
    }

    /** Nomor WA ditampilkan penuh hanya untuk admin dan kepala MPP. */
    public function canSeeFullPhone()
    {
        return $this->isAdmin() || $this->isKepalaMpp();
    }
}
