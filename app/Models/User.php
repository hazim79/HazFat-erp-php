<?php

namespace App\Models;

use App\Models\Company\Permission;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;

/**
 * المستخدم (القاعدة المركزية). صلاحياته محفوظة في قاعدة كل شركة (user_permissions)
 * لأن النظام المرجعي يحفظ Management داخل قاعدة الشركة.
 */
#[Fillable(['name', 'username', 'email', 'password', 'is_system_admin', 'language', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** @var array<string, bool>|null */
    private ?array $permissionCache = null;

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_system_admin' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function companies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class);
    }

    /** هل يملك المستخدم الصلاحية في قاعدة الشركة المفتوحة؟ مدير النظام يملك كل شيء. */
    public function hasPermission(string $key): bool
    {
        if ($this->is_system_admin) {
            return true;
        }

        if ($this->permissionCache === null) {
            $this->permissionCache = DB::connection('company')->table('user_permissions')
                ->join('permissions', 'permissions.id', '=', 'user_permissions.permission_id')
                ->where('user_permissions.user_id', $this->id)
                ->pluck('permissions.key')
                ->flip()->map(fn () => true)->all();
        }

        return isset($this->permissionCache[$key]);
    }

    /** @param list<string> $keys */
    public function syncPermissions(array $keys): void
    {
        $ids = Permission::whereIn('key', $keys)->pluck('id');
        $db = DB::connection('company');
        $db->transaction(function () use ($db, $ids) {
            $db->table('user_permissions')->where('user_id', $this->id)->delete();
            $db->table('user_permissions')->insert(
                $ids->map(fn ($id) => ['user_id' => $this->id, 'permission_id' => $id])->all()
            );
        });
        $this->permissionCache = null;
    }
}
