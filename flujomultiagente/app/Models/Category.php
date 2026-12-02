<?php

namespace App\Models;

use App\Traits\HasSqliteFallback;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\URL;

class Category extends Model
{
    use HasSqliteFallback;

    protected $fillable = ['title', 'url_clean', 'image', 'body', 'body_en', 'archive', 'description', 'description_en'];

    public function post()
    {
        return $this->hasMany(Post::class);
    }

    public function path($lang = 'es')
    {
        if ($lang == 'en') {
            return route('web-category-show-en', $this->url_clean);
        }

        return route('web-category-show', $this->url_clean);
    }

    public function getImageUrl()
    {
        if ($this->image == null) {
            return config('app')['double_public_folder'].'broken-img.png';
        }

        return URL::asset(config('app')['double_public_folder'].'images/logos/'.$this->image);
    }

    public function scopeSearch($query, ?string $search): void
    {
        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', '%'.$search.'%')
                    ->orWhere('url_clean', 'like', '%'.$search.'%');
            });
        }
    }

    public function scopePosted($query, ?string $posted): void
    {
        if ($posted) {
            $query->where('posted', $posted);
        }
    }

    public function scopeType($query, ?string $type): void
    {
        if ($type) {
            $query->where('type', $type);
        }
    }

    public function scopeLanguage($query, ?string $language): void
    {
        if ($language) {
            $query->where('language', $language);
        }
    }

    public function scopeCategoryId($query, ?int $categoryId): void
    {
        if ($categoryId) {
            $query->where('id', $categoryId);
        }
    }
}
