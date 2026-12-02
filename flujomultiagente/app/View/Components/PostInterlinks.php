<?php

namespace App\View\Components;

use App\Models\PostInterlink;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

class PostInterlinks extends Component
{
    /**
     * Create a new component instance.
     */
    public function __construct(
        public \App\Models\Post $post,
    ) {}

    /**
     * Get the view / contents that represent the component.
     */
    public function render(): View|Closure|string
    {
        $interlinks = PostInterlink::where('post_id', $this->post->id)
            ->where('language', $this->post->language ?: 'es')
            ->where('status', PostInterlink::STATUS_APPROVED)
            ->with(['prevPost.category', 'nextPost.category'])
            ->orderBy('sequence_order')
            ->get();

        return view('components.post-interlinks', compact('interlinks'));
    }
}
