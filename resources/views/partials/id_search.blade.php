<form class="search">
    <x-field name="search_id" :label="$label" :value="request('search_id')" inputmode="numeric" />
    <button class="button">Search</button>
    @if (request()->filled('search_id'))<a class="button is-plain" href="{{ url()->current() }}">Clear</a>@endif
</form>
