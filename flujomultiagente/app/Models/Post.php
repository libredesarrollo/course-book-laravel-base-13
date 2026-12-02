<?php

namespace App\Models;

// use Illuminate\Database\Eloquent\Factories\HasFactory;

use App\Traits\HasSqliteFallback;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\URL;

class Post extends Model
{
    use HasSqliteFallback;

    protected $fillable = ['title', 'url_clean', 'content', 'category_id', 'posted', 'noindex', 'description', 'final_content', 'aux_content', 'web_content', 'image', 'path', 'date', 'type', 'post_id_language', 'language'];
    // protected $with = ['category'];

    protected $casts = [
        'date' => 'date',
    ];

    public function setTitleAttribute($value)
    {
        // elimina todos los caracteres que MySQL utf8 no soporta (porque son de 4 bytes).
        $this->attributes['title'] = preg_replace('/[\x{10000}-\x{10FFFF}]/u', '', $value);
    }

    public function setFinalContentAttribute($value)
    {
        // elimina todos los caracteres que MySQL utf8 no soporta (porque son de 4 bytes).
        $this->attributes['final_content'] = preg_replace('/[\x{10000}-\x{10FFFF}]/u', '', $value);
    }

    public function path()
    {
        if ($this->type == 'advert') {
            return route('web-advert-show', [$this->url_clean]);
        } elseif ($this->type == 'book') {
            return route('web-book-show', [$this->url_clean]);
        }

        // post y curso
        return route('web-post-show', [$this->c_url_clean ?? $this->category->url_clean, $this->url_clean]);
    }

    public function category()
    {
        return $this->belongsTo(Category::class)
            ->select(['id', 'url_clean', 'title']);
    }

    // --- Interlinking automático ---

    // Ficha técnica generada por el LLM (1 por post e idioma)
    public function aiMetadata()
    {
        return $this->hasOne(PostAiMetadata::class);
    }

    // Enlaces calculados por track/categoría/idioma
    public function interlinks()
    {
        return $this->hasMany(PostInterlink::class);
    }

    public function postTutorialSectionClass()
    {
        return $this->hasOne(PostTutorialSectionClass::class);
    }

    public function postIdLanguage()
    {
        return $this->hasOne(Post::class, 'post_id_language');
    }

    public function tags()
    {
        return $this->morphToMany(Tag::class, 'taggable');
    }

    public function book()
    {
        return $this->hasOne(Book::class);
    }

    public function tutorial()
    {
        return $this->hasOne(Tutorial::class);
    }

    public function getImageUrl($url = true)
    {
        if ($url) {
            URL::asset(config('app')['double_public_folder'].'images/example/'.$this->path.'/'.$this->image);
        }

        return URL::asset(config('app')['double_public_folder'].'images/example/'.$this->path.'/'.$this->image);
        // return Storage::url($this->image);
    }

    // retorna un true para indicar si contiene un video
    public function containsVideo(): bool
    {
        return str($this->content)->contains('https://www.youtube.com/embed');
    }

    public static function get_by_title_and_c_url_clean($title, $data_category, $limit, $lang)
    {

        $posts = Post::select('posts.*', 'c.url_clean as c_url_clean')
            ->join('categories as c', 'c.id', '=', 'posts.category_id');

        $posts = $posts->where('language', $lang)->orderBy('posts.id', 'desc');
        // ->groupBy('posts.id');
        if ($limit != '' && is_numeric($limit)) {
            $posts = $posts->limit($limit);
        }

        if ($title != '') {
            // $title = explode(",", $title);

            $posts = $posts->where('posts.title', 'LIKE', '%'.$title.'%');
        }

        if ($data_category != '') {
            $posts = $posts->where('c.id', $data_category);
        }

        $posts = $posts->get();

        return $posts;
    }

    public static function getByIds($ids)
    {
        $posts = Post
            // ::from( 'posts as p' )
            ::select('posts.*', 'c.url_clean as c_url_clean', 'c.title as category')
                ->join('categories as c', 'c.id', '=', 'posts.category_id')
                ->whereIn('posts.id', $ids);

        $posts = $posts->get();

        return $posts;
    }

    // --- Scopes ---

    public function scopePublished($query)
    {
        return $query->where('posted', 'yes');
    }

    public function scopeByType($query, $types)
    {
        return $query->whereIn('type', (array) $types);
    }

    public function scopeByLanguage($query, $lang)
    {
        return $query->where('language', $lang);
    }

    public function scopeWithCategory($query)
    {
        return $query->join('categories', 'categories.id', '=', 'posts.category_id')
            ->select('posts.*', 'categories.title as category_title', 'categories.url_clean as c_url_clean');
    }

    public function scopeBySlug($query, $slug)
    {
        return $query->where('posts.url_clean', $slug);
    }

    public function scopeListingView($query)
    {
        return $query->join('categories', 'categories.id', '=', 'posts.category_id')
            ->select(
                'posts.id',
                'posts.title',
                'posts.date',
                'posts.image',
                'posts.path',
                'posts.url_clean',
                'posts.description',
                'posts.posted',
                'posts.language',
                'posts.post_id_language',
                'posts.type',
                'posts.created_at',
                'posts.updated_at',
                'posts.category_id',
                'categories.title as category',
                'categories.url_clean as c_url_clean'
            );
    }

    public function scopeSearchWords($query, $search)
    {
        if (trim($search)) {
            $words = explode(' ', $search);
            $query->where(function ($q) use ($words) {
                foreach ($words as $word) {
                    $cleanWord = trim($word);
                    if (! empty($cleanWord)) {
                        $q->where('posts.title', 'like', '%'.$cleanWord.'%');
                    }
                }
            });
        }

        return $query;
    }

    public function scopeFilterListing($query, array $filters = [])
    {
        $query->published()->listingView();

        if (! empty($filters['type'])) {
            if ($filters['type'] != 'post') {
                $query->byType($filters['type']);
            } else {
                // Default search behavior includes these three
                $query->byType(['courses', 'book', 'post']);
            }
        } elseif (isset($filters['types'])) {
            $query->byType($filters['types']);
        }

        if (! empty($filters['category_id'])) {
            $query->where('posts.category_id', $filters['category_id']);
        }

        if (! empty($filters['language'])) {
            $query->byLanguage($filters['language']);
        }

        if (! empty($filters['search'])) {
            $query->searchWords($filters['search']);
        }

        if (! empty($filters['ids'])) {
            $query->whereIn('posts.id', $filters['ids']);
        }

        if (! empty($filters['not_id'])) {
            $query->where('posts.id', '!=', $filters['not_id']);
        }

        return $query->orderBy('posts.date', 'desc')
            ->orderBy('posts.updated_at', 'desc')
            ->orderBy('posts.id', 'desc');
    }

    public static function getPaginateByType(?array $type, ?string $search = null, ?int $category_id = null, ?int $tag_id = null, ?string $lang = null)
    {
        $query = Post::published()
            ->byType($type)
            ->withCategory()
            ->orderBy('posts.date', 'desc')
            ->orderBy('posts.updated_at', 'desc')
            ->orderBy('posts.id', 'desc');

        if ($category_id) {
            $query->where('posts.category_id', $category_id);
        }
        if ($tag_id) {
            $query->join('taggables as t', 'taggable_id', '=', 'posts.id')
                ->where('tag_id', $tag_id);
        }
        if ($search) {
            $query->where('posts.title', 'like', '%'.$search.'%');
        }
        if ($lang) {
            $query->byLanguage($lang);
        }

        return $query->paginate(10);
    }

    public function getContentAttribute($value)
    {
        $userAgent = request()->header('User-Agent');
        if (request()->wantsJson() && (request()->header('X-Client') === 'flutter' || str_contains(strtolower($userAgent), 'dart'))) {
            return view('blog.api.post.show', compact('value'))->render();
        }

        return $value;
    }

    public function cleanContentForApi()
    {
        // 1. Eliminar caracteres invisibles, nulos y BOM.
        // Incluye varios caracteres de control y secuencias invisibles (como \u200b o \ufeff).
        $content = preg_replace('/[\x00-\x1F\x80-\x9F\x{FEFF}\x{200B}]/u', '', $this->content);

        // 2. Normalizar todos los tipos de saltos de línea a LF (\n).
        // Esto convierte CRLF (\r\n) y CR (\r) a LF (\n).
        $content = str_replace(["\r\n", "\r"], "\n", $content);

        // 3. Eliminar tabulaciones y múltiples espacios en blanco y consolidarlos a un solo espacio.
        $content = preg_replace('/\s+/', ' ', $content);

        // 4. Limpieza final de espacios extra al inicio/final de la cadena.
        $content = trim($content);

        // 5. Consolidar múltiples saltos de línea a solo dos (para evitar grandes huecos).
        $content = preg_replace('/\n{3,}/', "\n\n", $content);

        // 6. Soporte para divs anidados dentro de raw-html-embed
        $pattern_div = '/<div[^>]*class=["\']raw-html-embed["\'][^>]*>(?:(?>[^<]+)|(<div[^>]*>(?:(?1)|[^<])*<\/div>)|<(?!\/?div[^>]*>))*<\/div>/is';
        $content = preg_replace($pattern_div, '', $content);

        // 7. Eliminación de ENLACES POR BASE URL (Robusto contra orden de atributos y whitespace)
        $pattern_links_base = '/
                <a[^>]*?
                [\r\n\s]+href[\r\n\s]*=[\r\n\s]*["\'](?:
                    https?:\/\/academy\.desarrollolibre\.net[^"\']*|  
                    https?:\/\/(?:www\.)?amazon\.com[^"\']*|         
                    https?:\/\/leanpub\.com[^"\']*|                   
                    https?:\/\/play\.google\.com[^"\']*|              
                    https?:\/\/books\.apple\.com[^"\']*|              
                    https?:\/\/(?:www\.)?udemy\.com[^"\']*|        
                    https?:\/\/(?:www\.)?desarrollolibre\.gumroad\.com[^"\']*
                )["\'][^>]*>.*?<\/a>
            /ixs';

        $content = preg_replace($pattern_links_base, '', $content);

        // Asignar el contenido limpio a la propiedad temporal del modelo para exportar
        $this->content = trim($content);

        return $this;
    }

    public function learningRoute()
    {
        $tutorialId = $this->tutorial?->id;
        $tutorial2Id = $this->book?->tutorial_id;

        $packItem = TutorialPack::where('type', 'route')
            ->where(function ($query) use ($tutorialId, $tutorial2Id) {
                $query->where('post_id', $this->id);
                if ($tutorialId) {
                    $query->orWhere('tutorial_id', $tutorialId);
                }
                if ($tutorial2Id) {
                    $query->orWhere('tutorial_id', $tutorial2Id);
                }
            })->first();

        if ($packItem) {
            return TutorialPack::where('tag', $packItem->tag)
                ->whereNull('post_id')
                ->whereNull('tutorial_id')
                ->first();
        }

        return null;
    }
}
