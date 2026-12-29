<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_id',
    'name',
])]
class StorageAccount extends Model
{
    protected $table = 'tbl_storage_accounts';

    protected $primaryKey = 'storage_account_id';

    public function getRouteKeyName(): string
    {
        return 'storage_account_id';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    public function spaces(): HasMany
    {
        return $this->hasMany(Space::class, 'storage_account_id', 'storage_account_id');
    }
}
