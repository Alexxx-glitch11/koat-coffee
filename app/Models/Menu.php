<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Menu extends Model
{
    use SoftDeletes;

    public const STASIUN_BAR = 'bar';
    public const STASIUN_KITCHEN = 'kitchen';

    protected $table = 'menu';

    protected $fillable = ['nama', 'kategori', 'stasiun', 'harga', 'tersedia'];

    protected function casts(): array
    {
        return [
            'harga' => 'decimal:2',
            'tersedia' => 'boolean',
        ];
    }

    public function detailPesanan(): HasMany
    {
        return $this->hasMany(DetailPesanan::class, 'menu_id');
    }
}