<?php

namespace App\Ai\Services;

use App\Actions\ExtractPostMetadataAction;
use App\Ai\DTO\InterlinkPostBag;
use App\Ai\DTO\InterlinkTrackConfig;
use App\Ai\InterlinkAi;
use App\Models\InterlinkTrack;
use App\Models\Post;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Construye la secuencia ordenada de posts de un track mediante ordenamiento
 * iterativo ("bolsa de posts") controlado por PHP y el LLM local.
 *
 * El modelo nunca decide el orden completo de una vez: PHP mantiene la bolsa
 * y el LLM solo elige el siguiente eslabón, por lo que es imposible duplicar
 * IDs o dejar posts sin enlazar.
 */
class BuildInterlinkSequenceService
{
    public const DIFFICULTY_WEIGHTS = [
        'basico' => 0,
        'intermedio' => 1,
        'avanzado' => 2,
        'desconocido' => 1,
    ];

    public function __construct(
        protected InterlinkAi $ai,
        protected ExtractPostMetadataAction $extractMetadata,
    ) {}

    /**
     * Ejecuta el ordenamiento iterativo y retorna los posts ordenados.
     *
     * @param  ?Closure(string,int,int,string):void  $onProgress  (step, processed, total, message)
     * @return Collection<int, Post>
     */
    public function __invoke(InterlinkTrackConfig $config, ?Closure $onProgress = null): Collection
    {
        $query = Post::query()
            ->published()
            ->byLanguage($config->lang)
            ->where('category_id', $config->categoryId)
            ->whereIn('type', ['post', 'curso'])
            ->with(['category', 'tags']);

        if ($config->includeTagId !== null) {
            $query->whereHas('tags', fn ($q) => $q->where('tags.id', $config->includeTagId));
        }

        if (! empty($config->excludeTagIds)) {
            $query->whereDoesntHave('tags', fn ($q) => $q->whereIn('tags.id', $config->excludeTagIds));
        }

        $posts = $query->get();

        // Inyección del post raíz: si no está en la bolsa, se recupera solo si
        // pertenece a la misma categoría e idioma; si no, se omite con log.
        if ($config->rootPostId !== null && $posts->pluck('id')->contains($config->rootPostId) === false) {
            $root = Post::query()
                ->published()
                ->byLanguage($config->lang)
                ->where('category_id', $config->categoryId)
                ->where('id', $config->rootPostId)
                ->with(['category', 'tags'])
                ->first();

            if ($root) {
                Log::warning('BuildInterlinkSequenceService: root inyectado fuera de la bolsa filtrada', [
                    'category_id' => $config->categoryId,
                    'track_slug' => $config->trackSlug,
                    'lang' => $config->lang,
                    'root_post_id' => $config->rootPostId,
                ]);
                $posts->push($root);
            } else {
                Log::warning('BuildInterlinkSequenceService: post raíz omitido (no pertenece a categoría/idioma)', [
                    'category_id' => $config->categoryId,
                    'track_slug' => $config->trackSlug,
                    'lang' => $config->lang,
                    'root_post_id' => $config->rootPostId,
                ]);
            }
        }

        $total = $posts->count();
        $processed = 0;

        // Enriquece metadata de cada post (sin force: si el hash coincide se reusa).
        $posts->each(function (Post $post, int $index) use ($config, &$processed, $onProgress, $total) {
            $this->extractMetadata($post, force: false);
            $processed++;
            if ($onProgress) {
                $onProgress('metadata', $processed, $total, "Metadata de post {$post->id}");
            }
        });
        $this->synchronizeTrack($config, $posts->first()?->id);

        // Bolsa ligera y mapa id => Post (conserva fecha para fallback determinista).
        $bag = $posts->map(fn (Post $post) => InterlinkPostBag::fromPost($post));
        $modelsById = $posts->keyBy('id');

        $sequence = [];

        // --- Inicio de secuencia ---
        if ($config->rootPostId !== null && $bag->pluck('id')->contains($config->rootPostId)) {
            $sequence[] = $config->rootPostId;
            $bag = $bag->reject(fn (InterlinkPostBag $entry) => $entry->id === $config->rootPostId);
            $processed++;
            if ($onProgress) {
                $onProgress('sequence_start', $processed, $total, "Post raíz {$config->rootPostId} fijado como inicio");
            }
        } else {
            $firstId = $this->ai->selectFirst($bag);
            $sequence[] = $firstId;
            $bag = $bag->reject(fn (InterlinkPostBag $entry) => $entry->id === $firstId);
            $processed++;
            if ($onProgress) {
                $onProgress('sequence_start', $processed, $total, "Inicio elegido: {$firstId}");
            }
        }

        // --- Bucle iterativo: elegir siguiente de la bolsa ---
        while ($bag->isNotEmpty()) {
            $currentBag = $bag->first();
            $currentModel = $modelsById[$currentBag->id] ?? null;

            $selectedId = $this->ai->selectNext($currentModel, $bag);

            // Valida que el elegido pertenezca a la bolsa.
            if (! $bag->pluck('id')->contains($selectedId)) {
                Log::warning('BuildInterlinkSequenceService: ID alucinado, aplicando fallback determinista', [
                    'category_id' => $config->categoryId,
                    'track_slug' => $config->trackSlug,
                    'lang' => $config->lang,
                    'invalid_id' => $selectedId,
                ]);
                $selectedId = $this->deterministicFallback($bag, $modelsById);
            }

            $sequence[] = $selectedId;
            $bag = $bag->reject(fn (InterlinkPostBag $entry) => $entry->id === $selectedId);
            $processed++;
            if ($onProgress) {
                $onProgress('sequence', $processed, $total, "Siguiente: {$selectedId}");
            }
        }

        return $modelsById->only($sequence)->values();
    }

    /**
     * Sincroniza (o crea) el track en interlink_tracks.
     */
    protected function synchronizeTrack(InterlinkTrackConfig $config, ?int $rootPostId): void
    {
        InterlinkTrack::updateOrCreate(
            [
                'category_id' => $config->categoryId,
                'language' => $config->lang,
                'slug' => $config->trackSlug,
            ],
            [
                'name' => ucfirst($config->trackSlug),
                'description' => null,
                'root_post_id' => $rootPostId,
                'is_active' => true,
            ]
        );
    }

    /**
     * Fallback determinista cuando el LLM devuelve un ID inválido.
     *
     * Ordena por peso de dificultad y luego por fecha más antigua.
     */
    protected function deterministicFallback(Collection $bag, Collection $modelsById): int
    {
        return $bag->sortBy(fn (InterlinkPostBag $entry) => [
            self::DIFFICULTY_WEIGHTS[$entry->difficultyLevel] ?? 1,
            $modelsById[$entry->id]?->date ?? null,
        ])->first()->id;
    }
}
