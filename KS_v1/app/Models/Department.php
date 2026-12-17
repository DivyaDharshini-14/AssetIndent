<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Department extends Model
{
    protected $fillable = [
        'department_name',
        'status',
        'is_default_store',
    ];

    protected $casts = [
        'is_default_store' => 'boolean',
    ];

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    /**
     * Resolve the single active Default To Store configured in Master -> Department.
     */
    public static function defaultToStore(): ?self
    {
        return static::query()
            ->active()
            ->where('is_default_store', true)
            ->first();
    }

  public function users()
    {
        return $this->belongsToMany(User::class, 'department_user');
    }

    public function scopeVisibleToUser($query, $user)
    {
        // Super Admin / Admin → see all departments
        if ($user->hasAnyRole(['superadmin', 'Super Admin', 'Admin'])) {
            return $query;
        }

        $departmentIds = $user->departments()->pluck('departments.id');

        return $query->where(function ($q) use ($departmentIds) {
                    // Asset belongs to user's branch
                    $q->whereIn('id', $departmentIds);
        });
        
    }
}
