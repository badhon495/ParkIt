<form class="search">
    <x-field name="search_field" label="Search by" :value="request('search_field', 'area')" :options="$fields" empty="Any" />
    <x-field name="search_value" label="Search for" type="search" :value="request('search_value')" />
    <button class="button">Search</button>
    @if (request()->filled('search_value'))<a class="button is-plain" href="{{ url()->current() }}">Clear</a>@endif
</form>
