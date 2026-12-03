<div class="subnav">
    <a href="{{ route('admin.polls.show', $poll) }}" @class(['active' => request()->routeIs('admin.polls.show')])>Опрос</a>
    <a href="{{ route('admin.links.index', $poll) }}" @class(['active' => request()->routeIs('admin.links.*')])>Короткие ссылки</a>
    <a href="{{ route('admin.responses.index', $poll) }}" @class(['active' => request()->routeIs('admin.responses.*')])>Ответы</a>
    <a href="{{ route('admin.stats.show', $poll) }}" @class(['active' => request()->routeIs('admin.stats.*')])>Статистика</a>
</div>
