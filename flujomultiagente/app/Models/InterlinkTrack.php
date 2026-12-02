<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Ruta de aprendizaje dentro de una categoría (ej. 'laravel-base').
 *
 * Varios tracks pueden compartir el mismo post raíz (root_post_id).
 */
class InterlinkTrack extends Model
{
    protected $table = 'interlink_tracks';

    protected $fillable = [
        'category_id',
        'language',
        'slug',
        'name',
        'description',
        'root_post_id',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function rootPost(): BelongsTo
    {
        return $this->belongsTo(Post::class, 'root_post_id');
    }

    public function runs(): HasMany
    {
        return $this->hasMany(InterlinkRun::class, 'track_slug', 'slug');
    }

    public function scopeForLanguage($query, string $language)
    {
        return $query->where('language', $language);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
