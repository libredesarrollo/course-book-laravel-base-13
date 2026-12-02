<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Enlace calculado para un post dentro de un track concreto.
 *
 * Guarda el vecino anterior/siguiente y los textos de enganche generados,
 * además del orden secuencial dentro de la ruta.
 */
class PostInterlink extends Model
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_APPROVED = 'approved';

    protected $table = 'post_interlinks';

    protected $fillable = [
        'post_id',
        'category_id',
        'language',
        'track_slug',
        'prev_post_id',
        'next_post_id',
        'prev_hook_text',
        'next_hook_text',
        'sequence_order',
        'status',
    ];

    protected $casts = [
        'sequence_order' => 'integer',
    ];

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function prevPost(): BelongsTo
    {
        return $this->belongsTo(Post::class, 'prev_post_id');
    }

    public function nextPost(): BelongsTo
    {
        return $this->belongsTo(Post::class, 'next_post_id');
    }

    public function scopeForLanguage($query, string $language)
    {
        return $query->where('language', $language);
    }

    public function scopeApproved($query)
    {
        return $query->where('status', self::STATUS_APPROVED);
    }

    public function scopeForTrack($query, string $trackSlug)
    {
        return $query->where('track_slug', $trackSlug);
    }
}
