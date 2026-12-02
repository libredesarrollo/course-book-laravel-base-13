@php
use App\Models\Category;
use App\Models\InterlinkRun;
use App\Models\Post;
use App\Models\Tag;
use App\Models\PostInterlink;
use Flux\Flux;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Interlinks IA')] class extends Component
{
    public string $category_id = '';
    public string $track_slug = '';
    public ?int $root_post_id = null;
    public ?int $include_tag_id = null;
    public array $exclude_tag_ids = [];
    public bool $auto_approve = false;
    public string $lang = 'es';
    public string $status_filter = '';

    public array $categories = [];
    public array $tags = [];
    public array $root_posts = [];
    public array $runs = [];

    public function mounting(): void
    {
        $this->categories = Category::orderBy('title')->pluck('title', 'id')->toArray();
        $this->tags = Tag::orderBy('title')->pluck('title', 'id')->toArray();
        $this->loadRuns();
    }

    public function loadRuns(): void
    {
        $query = InterlinkRun::query()->with('category');

        if ($this->status_filter !== '') {
            $query->where('status', $this->status_filter);
        }

        $this->runs = $query->orderByDesc('created_at')->limit(50)->get()->toArray();
    }

    public function updatedRootPostId(): void
    {
        if (! $this->category_id || ! $this->lang) {
            $this->root_posts = [];
            return;
        }

        $this->root_posts = Post::query()
            ->published()
            ->byLanguage($this->lang)
            ->where('category_id', $this->category_id)
            ->orderBy('title')
            ->limit(100)
            ->get(['id', 'title'])
            ->map(fn ($p) => ['id' => $p->id, 'title' => $p->title])
            ->toArray();
    }

    public function createRun(): void
    {
        $this->validate([
            'category_id' => 'required|integer|exists:categories,id',
            'track_slug' => 'required|string|max:120|alpha_dash',
            'lang' => 'required|in:es,en',
            'include_tag_id' => 'nullable|integer|exists:tags,id',
            'exclude_tag_ids' => 'array',
            'exclude_tag_ids.*' => 'integer|exists:tags,id',
            'root_post_id' => 'nullable|integer|exists:posts,id',
            'auto_approve' => 'boolean',
        ]);

        $config = [
            'categoryId' => (int) $this->category_id,
            'trackSlug' => $this->track_slug,
            'lang' => $this->lang,
            'includeTagId' => $this->include_tag_id,
            'excludeTagIds' => $this->exclude_tag_ids,
            'rootPostId' => $this->root_post_id,
            'autoApprove' => $this->auto_approve,
        ];

        $run = InterlinkRun::create([
            'category_id' => $this->category_id,
            'track_slug' => $this->track_slug,
            'language' => $this->lang,
            'config' => $config,
            'status' => InterlinkRun::STATUS_PENDING,
            'total_posts' => 0,
            'processed_posts' => 0,
        ]);

        \App\Jobs\ProcessCategoryInterlinksJob::dispatch($run);

        $this->reset(['category_id', 'track_slug', 'root_post_id', 'include_tag_id', 'exclude_tag_ids', 'auto_approve']);
        $this->loadRuns();

        $this->dispatch('notify', message: "Track {$this->track_slug} enviado a la cola IA (Run #{$run->id}).", type: 'success');
    }

    public function approveTrack(int $runId): void
    {
        $run = InterlinkRun::find($runId);

        if (! $run) {
            $this->dispatch('notify', message: 'Run no encontrado.', type: 'error');
            return;
        }

        PostInterlink::where('category_id', $run->category_id)
            ->where('track_slug', $run->track_slug)
            ->where('language', $run->language)
            ->update(['status' => InterlinkRun::STATUS_APPROVED]);

        $this->loadRuns();

        $this->dispatch('notify', message: 'Todos los enlaces del track aprobados.', type: 'success');
    }

    public function render()
    {
        return view('pages::dashboard.interlink.list');
    }
}
@endphp

<div class="space-y-6">
    <div>
        <h2 class="text-xl font-semibold text-gray-900">Interlinks IA — Administración</h2>
        <p class="text-sm text-gray-500">Lanza rutas de interlinking automático por categoría y track con LLM local.</p>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- Formulario de nuevo run -->
        <div class="bg-white p-6 rounded-xl border border-gray-200 shadow-sm">
            <h3 class="text-base font-semibold text-gray-900 mb-4">Nuevo track de interlinking</h3>

            <form wire:submit.prevent="createRun" class="space-y-4">
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">Categoría</label>
                    <select wire:model="category_id" class="w-full border border-gray-300 rounded-md px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                        <option value="">Seleccionar categoría</option>
                        @foreach ($categories as $id => $title)
                            <option value="{{ $id }}">{{ $title }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">Slug del track</label>
                    <input type="text" wire:model="track_slug" placeholder="laravel-base" class="w-full border border-gray-300 rounded-md px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                    <p class="text-xs text-gray-400 mt-1">Ej: laravel-base, laravel-livewire, laravel-inertia</p>
                </div>

                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">Idioma</label>
                    <select wire:model="lang" class="w-full border border-gray-300 rounded-md px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                        <option value="es">Español</option>
                        <option value="en">Inglés</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">Tag requerido (opcional)</label>
                    <select wire:model="include_tag_id" class="w-full border border-gray-300 rounded-md px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                        <option value="">Ninguno</option>
                        @foreach ($tags as $id => $title)
                            <option value="{{ $id }}">{{ $title }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">Tags a excluir</label>
                    <select wire:model="exclude_tag_ids" multiple class="w-full border border-gray-300 rounded-md px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500" size="4">
                        @foreach ($tags as $id => $title)
                            <option value="{{ $id }}">{{ $title }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">Post raíz opcional</label>
                    <select wire:model="root_post_id" class="w-full border border-gray-300 rounded-md px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                        <option value="">Ninguno (LLM elige el inicio)</option>
                        @foreach ($root_posts as $post)
                            <option value="{{ $post['id'] }}">{{ $post['title'] }}</option>
                        @endforeach
                    </select>
                    @if ($category_id && empty($root_posts))
                        <p class="text-xs text-gray-400 mt-1">Selecciona categoría para ver posts raíz disponibles.</p>
                    @endif
                </div>

                <div class="flex items-center gap-2">
                    <input type="checkbox" wire:model="auto_approve" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                    <label class="text-sm text-gray-700">Auto-aprobar enlaces</label>
                </div>

                <button type="submit" class="w-full bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-2 rounded-md font-medium text-sm transition">
                    Enviar a cola IA
                </button>
            </form>
        </div>

        <!-- Historial de runs -->
        <div class="bg-white p-6 rounded-xl border border-gray-200 shadow-sm">
            <h3 class="text-base font-semibold text-gray-900 mb-4">Historial de ejecuciones</h3>

            <div class="flex gap-2 mb-4">
                <select wire:model="status_filter" class="border border-gray-300 rounded-md px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500">
                    <option value="">Todos los estados</option>
                    <option value="pending">Pendiente</option>
                    <option value="processing">Procesando</option>
                    <option value="completed">Completado</option>
                    <option value="failed">Falló</option>
                </select>
                <button wire:click="loadRuns" class="text-xs bg-gray-100 hover:bg-gray-200 text-gray-700 px-3 py-1.5 rounded-md transition">Actualizar</button>
            </div>

            <table class="w-full text-sm border-collapse">
                <thead>
                <tr class="border-b border-gray-200 text-left text-xs font-semibold text-gray-500">
                    <th class="pb-3">Run</th>
                    <th class="pb-3">Categoría</th>
                    <th class="pb-3">Track</th>
                    <th class="pb-3 w-24">Idioma</th>
                    <th class="pb-3 w-20">Progreso</th>
                    <th class="pb-3 w-16">Estado</th>
                    <th class="pb-3">Paso</th>
                    <th class="pb-3 w-20">Acciones</th>
                </tr>
                </thead>
                <tbody class="text-gray-700">
                @foreach ($runs as $run)
                    <tr class="border-b border-gray-100 hover:bg-gray-50">
                        <td class="py-3 font-mono">{{ $run['id'] }}</td>
                        <td class="py-3">{{ $run['category']['title'] ?? '-' }}</td>
                        <td class="py-3 font-mono text-gray-600">{{ $run['track_slug'] }}</td>
                        <td class="py-3">{{ $run['language'] }}</td>
                        <td class="py-3">
                            <div class="w-full bg-gray-100 rounded-full h-2">
                                <div class="bg-indigo-600 h-2 rounded-full" style="width: {{ $run['processed_posts'] > 0 && $run['total_posts'] > 0 ? round(($run['processed_posts'] / $run['total_posts']) * 100) : 0 }}%"></div>
                            </div>
                            <div class="text-xs text-gray-500 mt-1">{{ $run['processed_posts'] }} / {{ $run['total_posts'] }}</div>
                        </td>
                        <td class="py-3">
                            <span class="px-2 py-0.5 rounded-full text-xs font-medium
                                @switch($run['status'])
                                    @case('pending') bg-yellow-100 text-yellow-700 @break
                                    @case('processing') bg-blue-100 text-blue-700 @break
                                    @case('completed') bg-green-100 text-green-700 @break
                                    @default bg-red-100 text-red-700 @endswitch
                            ">
                                {{ ucfirst($run['status']) }}
                            </span>
                        </td>
                        <td class="py-3 text-gray-500 truncate max-w-xs">{{ $run['current_step'] ?? '-' }}</td>
                        <td class="py-3">
                            @if ($run['status'] === 'completed')
                                <button wire:click="approveTrack({{ $run['id'] }})" class="text-xs bg-indigo-600 hover:bg-indigo-700 text-white px-2 py-1 rounded transition">Aprobar track</button>
                            @elseif ($run['status'] === 'failed')
                                <span class="text-xs text-red-600">{{ $run['error_message'] ?? 'Error' }}</span>
                            @else
                                <span class="text-xs text-gray-400">—</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="py-6 text-center text-gray-500">Sin ejecuciones registradas.</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
