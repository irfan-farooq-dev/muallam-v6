{{-- The buttons at the top of every classroom page; $current is the page that is open. --}}
@inject('classroomPages', 'App\Services\Course\ClassroomPages')
<nav class="d-flex flex-wrap gap-2" aria-label="Classroom pages" data-classroom-pages>
    @foreach ($classroomPages->for($course, auth()->user()) as $page)
        <a href="{{ $page['url'] }}" @class(['btn btn-sm', 'btn-accent' => $page['key'] === $current, 'btn-outline-accent' => $page['key'] !== $current])
           @if ($page['key'] === $current) aria-current="page" @endif data-classroom-page="{{ $page['key'] }}"><i class="bi {{ $page['icon'] }} me-1"></i>{{ $page['label'] }}</a>
    @endforeach
</nav>
