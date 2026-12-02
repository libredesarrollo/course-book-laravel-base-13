<?php

namespace App\Ai\Services;

use App\Ai\DTO\InterlinkTrackConfig;
use App\Ai\InterlinkAi;
use App\Models\Post;
use App\Models\PostInterlink;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Redacta los textos de enganche contextuales de una secuencia lineal y los
 * persiste en post_interlinks.
 *
 * Cada registro queda vinculado a (post_id, category_id, track_slug, language).
 * Los textos usan los placeholders [[LINK_NEXT]] y [[LINK_PREV]] para que el
 * componente Blade los convierta en enlaces reales al renderizar.
 */
class GenerateCategoryInterlinksService
{
    public function __construct(
        protected BuildInterlinkSequenceService $buildSequence,
        protected InterlinkAi $ai,
    ) {}

    /**
     * Genera y guarda los interlinks de un track.
     *
     * @param  ?Closure(string,int,int,string):void  $onProgress  (step, processed, total, message)
     * @return Collection<int, Post>  secuencia ordenada
     */
    public function __invoke(InterlinkTrackConfig $config, ?Closure $onProgress = null): Collection
    {
        $sequence = ($this->buildSequence)($config, $onProgress);
        $total = $sequence->count();
        $processed = 0;

        $language = $config->lang;
        $categoryId = $config->categoryId;
        $trackSlug = $config->trackSlug;

        // IDs de posts que forman parte de la nueva secuencia (para limpiar obsoletos).
        $newSequenceIds = $sequence->pluck('id')->map(fn ($id) => (int) $id)->all();

        $sequence->each(function (Post $current, int $index) use (
            $sequence, $language, $categoryId, $trackSlug,
            &$processed, $total, $onProgress, $newSequenceIds
        ) {
            $previous = $index > 0 ? $sequence->get($index - 1) : null;
            $next = $index < $total - 1 ? $sequence->get($index + 1) : null;

            $hooks = $previous || $next
                ? $this->ai->hooks($current, $previous, $next, $language)
                : ['prev_hook_text' => null, 'next_hook_text' => null];

            PostInterlink::updateOrCreate(
                [
                    'post_id' => $current->id,
                    'category_id' => $categoryId,
                    'track_slug' => $trackSlug,
                    'language' => $language,
                ],
                [
                    'prev_post_id' => $previous?->id,
                    'next_post_id' => $next?->id,
                    'prev_hook_text' => $hooks['prev_hook_text'],
                    'next_hook_text' => $hooks['next_hook_text'],
                    'sequence_order' => $index,
                    'status' => $this->statusForRun($config),
                ]
            );

            $processed++;
            if ($onProgress) {
                $onProgress('hooks', $processed, $total, "Hooks de post {$current->id}");
            }
        });

        // Elimina registros obsoletos de este track que ya no forman parte de la secuencia.
        PostInterlink::where('category_id', $categoryId)
            ->where('track_slug', $trackSlug)
            ->where('language', $language)
            ->whereNotIn('post_id', $newSequenceIds)
            ->delete();

        Log::info('GenerateCategoryInterlinksService: secuencia persistida', [
            'category_id' => $categoryId,
            'track_slug' => $trackSlug,
            'lang' => $language,
            'posts' => $total,
        ]);

        return $sequence;
    }

    /**
     * Estado inicial según si se auto-aprueba.
     */
    protected function statusForRun(InterlinkTrackConfig $config): string
    {
        return $config->autoApprove ? PostInterlink::STATUS_APPROVED : PostInterlink::STATUS_DRAFT;
    }
}
