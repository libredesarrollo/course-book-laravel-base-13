<?php

namespace App\Models;

use App\Traits\HasSqliteFallback;
use Illuminate\Database\Eloquent\Model;

class Tag extends Model
{
    use HasSqliteFallback;

    protected $fillable = ['title', 'url_clean'];

    public function post()
    {
        return $this->hasMany(Post::class);
    }

    public function myPost()
    {
        return $this->belongsToMany(Post::class, 'taggables', 'tag_id', 'taggable_id');
    }

    /* protected $maps = [
         'title' => 'coolName1'
     ];*/

    // quiatar esto de la segunda version de la app de Android
    protected $appends = ['coolName1'];

    public function getCoolName1Attribute()
    {
        return $this->attributes['title'];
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

    // protected $hidden = ['title'];
}
