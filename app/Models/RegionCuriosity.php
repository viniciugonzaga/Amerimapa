<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Curiosidade de uma região do mapa (modo Curiosidades e retorno do Treino). */
class RegionCuriosity extends Model
{
    protected $fillable = ['region_id', 'text', 'sort_order'];

    public function region(): BelongsTo
    {
        return $this->belongsTo(MapRegion::class, 'region_id');
    }
}
