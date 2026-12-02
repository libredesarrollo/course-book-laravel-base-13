<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Auditoría de una ejecución del pipeline de interlinking.
 *
 * Permite saber qué se procesó, en qué paso falló y con qué configuración
 * (tag incluido/excluido, raíz, auto-aprobado, tipos de post).
 */
class InterlinkRun extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED = 'failed';

    protected $table = 'interlink_runs';

    protected $fillable = [
        'category_id',
        'track_slug',
        'language',
        'config',
        'status',
        'total_posts',
        'processed_posts',
        'current_step',
        'error_message',
        'started_at',
        'finished_at',
    ];

    protected $casts = [
        'config' => 'array',
        'total_posts' => 'integer',
        'processed_posts' => 'integer',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function scopeForLanguage($query, string $language)
    {
        return $query->where('language', $language);
    }

    public function scopeForStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    public function isFinished(): bool
    {
        return in_array($this->status, [self::STATUS_COMPLETED, self::STATUS_FAILED], true);
    }

    public function progressPercent(): int
    {
        if ($this->total_posts <= 0) {
            return 0;
        }

        return (int) round(($this->processed_posts / $this->total_posts) * 100);
    }
}
