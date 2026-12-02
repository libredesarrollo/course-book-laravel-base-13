<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ficha técnica enriquecida por el LLM para cada post.
 *
 * Se genera 1 post por llamada (título, descripción y content) para que el
 * modelo local tenga todo el contexto disponible sin distracciones.
 */
class PostAiMetadata extends Model
{
    protected $table = 'post_ai_metadata';

    protected $fillable = [
        'post_id',
        'language',
        'difficulty_level',
        'prerequisites',
        'key_concepts',
        'learning_objective',
        'content_hash',
    ];

    protected $casts = [
        'prerequisites' => 'array',
        'key_concepts' => 'array',
    ];

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function scopeForLanguage($query, string $language)
    {
        return $query->where('language', $language);
    }
}
