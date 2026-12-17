<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

class User extends Authenticatable
{
    use HasFactory, Notifiable, HasRoles, HasApiTokens;

    /**
     * Mass assignable attributes
     */
    protected $fillable = [        
        // AUTH
        'name',
        'emp_code',
        'date_of_joining',
        'mobile_number',
        'email',
        'designation_id',
        'is_user',
        'password',
        'role_id',
        'employee_status',
        'company_id',
        'branch_id',
        'default_to_store_id',
        'is_department_head',
    ];

    /**
     * Hidden attributes
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Cast attributes
     */
    protected $casts = [
        'email_verified_at'  => 'datetime',
        'password'           => 'hashed',
        'date_of_joining'    => 'date',
    ];

    protected static function booted()
    {
        static::creating(function ($user) {

           

            if (empty($user->password)) {
                $user->password = Hash::make(Str::random(16));
            } 

           
        });

        
    }

    

    /* ===========================
       RELATIONSHIPS
       =========================== */

    public function designation()
    {
        return $this->belongsTo(Designation::class);
    }

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function defaultToStore()
    {
        return $this->belongsTo(Department::class, 'default_to_store_id');
    }

    public function allowedToStores()
    {
        return $this->belongsToMany(Department::class, 'user_allowed_to_stores')->withTimestamps();
    }

    /**
     * Resolve the active allowed To Stores for this user.
     * Default To Store is always counted as allowed without duplicating it into the pivot table.
     * Falls back to the global Default To Store if the user has none configured.
     *
     * @return \Illuminate\Support\Collection<int, Department>
     */
    public function resolvedAllowedToStores(): \Illuminate\Support\Collection
    {
        $stores = $this->allowedToStores()
            ->active()
            ->orderBy('department_name')
            ->get()
            ->keyBy('id');

        if (config('app.enable_user_default_to_store', false)) {
            if ($this->default_to_store_id) {
                $userDefault = Department::query()
                    ->active()
                    ->whereKey($this->default_to_store_id)
                    ->first();
                if ($userDefault) {
                    $stores->put($userDefault->id, $userDefault);
                }
            }

            if ($stores->isEmpty()) {
                $globalDefault = Department::defaultToStore();
                if ($globalDefault) {
                    $stores->put($globalDefault->id, $globalDefault);
                }
            }
        } else {
            // Flag off: ignore per-user default_to_store_id; always include global Default To Store + allowedToStores.
            $globalDefault = Department::defaultToStore();
            if ($globalDefault) {
                $stores->put($globalDefault->id, $globalDefault);
            }
        }

        return $stores->sortBy('department_name', SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    /**
     * Resolve the user's active Default To Store, falling back to the global Default To Store
     * (or the user's first allowed store if no global default is in their allowed list).
     */
    public function resolvedDefaultToStore(): ?Department
    {
        if (config('app.enable_user_default_to_store', false) && $this->default_to_store_id) {
            $store = Department::query()
                ->active()
                ->whereKey($this->default_to_store_id)
                ->first();
            if ($store) {
                return $store;
            }
        }

        $globalDefault = Department::defaultToStore();
        if (! config('app.enable_user_default_to_store', false)) {
            return $globalDefault ?? $this->resolvedAllowedToStores()->first();
        }

        $allowed = $this->resolvedAllowedToStores();
        if ($globalDefault && $allowed->contains('id', $globalDefault->id)) {
            return $globalDefault;
        }

        return $allowed->first() ?? $globalDefault;
    }

    public function branches()
    {
        return $this->belongsToMany(Branch::class, 'branch_user')->withTimestamps();
    }

    public function hasBranch(?int $branchId): bool
    {
        if ($branchId === null) {
            return false;
        }

        return $this->branches->contains('id', $branchId);
    }

    public function departments()
    {
        return $this->belongsToMany(Department::class, 'department_user')->withTimestamps();
    }


    public function companies()
    {
        return $this->belongsToMany(Company::class, 'company_user')->withTimestamps();
    }


    public function scopeVisibleToUser($query, $user)
    {
        // SUPER ADMIN → See all users
        if ($user->hasRole('superadmin')) {
            return $query;
        }

        // DEPARTMENT HEAD → Branch + Department based users
        if ($user->is_department_head) {

            $branchIds = $user->branches()->pluck('branches.id');           

            return $query->where(function ($q) use ($branchIds, $user) {

                $q->where(function ($sub) use ($branchIds) {

                    $sub->whereHas('branches', function ($b) use ($branchIds) {
                        $b->whereIn('branches.id', $branchIds);
                    });

                })
                ->orWhere('id', $user->id);
            });
        }

        // NORMAL USER → Only self
        return $query->where('id', $user->id);
    }

    public function scopeEmployeesInBranch(Builder $query, int $branchId): Builder
    {
        if ($branchId <= 0) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $q) use ($branchId): void {
            $q->where('branch_id', $branchId)
                ->orWhereHas('branches', function (Builder $b) use ($branchId): void {
                    $b->where('branches.id', $branchId);
                });
        });
    }

    /**
     * Active settings records (User + Employee) eligible for asset assignment on a branch.
     */
    public function scopeActiveAssigneesForBranch(Builder $query, int $branchId): Builder
    {
        return $query
            ->where('employee_status', 'active')
            ->where('id', '!=', 1)
            ->employeesInBranch($branchId)
            ->orderBy('name');
    }

    

    
}
