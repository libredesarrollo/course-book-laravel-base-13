<?php

namespace App\Actions;

use App\Ai\InterlinkAi;
use App\Models\Post;
use App\Models\PostAiMetadata;
use Illuminate\Support\Facades\Log;

/**
 * Extrae y persiste la metadata IA de un post.
 *
 * Es idempotente: si ya existe una ficha con el mismo content_hash y no se
 * fuerza la regeneración, retorna el registro existente sin llamar al LLM.
 */
class ExtractPostMetadataAction
{
    public function __construct(
        protected ?InterlinkAi $ai = null,
    ) {}

    public function __invoke(Post $post, bool $force = false): ?PostAiMetadata
    {
        return $this->handle($post, $force);
    }

    public function handle(Post $post, bool $force = false): ?PostAiMetadata
    {
        $ai = $this->ai ?? new InterlinkAi();
        $language = $post->language ?: 'es';

        $contentHash = $ai->contentHash($post);

        if (! $force) {
            $existing = PostAiMetadata::where('post_id', $post->id)
                ->where('language', $language)
                ->first();

            if ($existing && $existing->content_hash === $contentHash) {
                return $existing;
            }
        }

        try {
            $metadata = $ai->metadata($post, $language);
        } catch (\Throwable $e) {
            Log::error('ExtractPostMetadataAction: falló el LLM tras reintentos', [
                'post_id' => $post->id,
                'language' => $language,
                'error' => $e->getMessage(),
            ]);

            return null;
        }

        return PostAiMetadata::updateOrCreate(
            [
                'post_id' => $post->id,
                'language' => $language,
            ],
            [
                'difficulty_level' => $metadata['difficulty_level'],
                'prerequisites' => $metadata['prerequisites'],
                'key_concepts' => $metadata['key_concepts'],
                'learning_objective' => $metadata['learning_objective'],
                'content_hash' => $contentHash,
            ]
        );
    }
}
