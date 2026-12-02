@props(['interlinks'])

@if ($interlinks->isEmpty())
    @php
    @endphp
@else
    <div class="mt-8 space-y-4">
        @foreach ($interlinks as $link)
            @php
                $next = $link->nextPost;
                $prev = $link->prevPost;
                $nextText = $link->next_hook_text;
                $prevText = $link->prev_hook_text;
            @endphp

            <div class="bg-white border border-gray-200 rounded-xl p-5 shadow-sm">
                <!-- Enganche hacia el siguiente -->
                @if ($next && $nextText)
                    <div class="mb-4 border-l-4 border-indigo-500 bg-indigo-50 p-4 rounded-r-lg">
                        <p class="text-sm text-indigo-900 leading-relaxed mb-2">
                            {!! str_replace('[[LINK_NEXT]]', '<a href="'.$next->path().'" class="font-semibold text-indigo-600 hover:underline hover:text-indigo-700">'.e($next->title).'</a>', e($nextText)) !!}
                        </p>
                    </div>
                @endif

                <!-- Enganche hacia el anterior -->
                @if ($prev && $prevText)
                    <div class="border-l-4 border-slate-500 bg-slate-50 p-4 rounded-r-lg">
                        <p class="text-sm text-slate-800 leading-relaxed">
                            {!! str_replace('[[LINK_PREV]]', '<a href="'.$prev->path().'" class="font-semibold text-slate-600 hover:underline hover:text-slate-800">'.e($prev->title).'</a>', e($prevText)) !!}
                        </p>
                    </div>
                @endif
            </div>
        @endforeach
    </div>
@endif
