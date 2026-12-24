{{-- Shared by the list and edit pages. $garage is null when listing a new one. --}}
@php $new = $garage === null; @endphp
@if ($errors->any())<p class="notice is-error" role="alert">Some details need fixing. They are marked below.</p>@endif
<form class="form" method="POST" enctype="multipart/form-data">
    @csrf
    <div class="columns">
        <x-field name="division" label="Division" :value="$garage?->division" :options="config('parkit.divisions')" required />
        <x-field name="area" label="Area" :value="$garage?->area" :options="config('parkit.areas_by_division')" required />
    </div>
    <x-field name="address" label="Address" :value="$garage?->location" hint="House, road and anything that helps a driver find the gate" maxlength="500" optional />
    <div class="columns is-four">
        <x-field name="place_type" label="Place" :value="$garage?->parking_type" :options="config('parkit.place_types')" required />
        <x-field name="indoor" label="Indoor or outdoor" :value="$garage?->indoor" :options="['indoor' => 'Indoor', 'outdoor' => 'Outdoor']" required />
        <x-field name="cc_camera" label="CC camera" :value="$new ? null : (int) $garage->camera" :options="['1' => 'Yes', '0' => 'No']" required />
        <x-field name="guard" label="Guard" :value="$new ? null : (int) $garage->guard" :options="['1' => 'Yes', '0' => 'No']" required />
    </div>
    <x-field name="garage_photos[]" label="{{ $new ? 'Garage photos' : 'Add garage photos' }}" type="file" accept="image/jpeg,image/png,image/webp" hint="Up to 8 at a time, 5 MB each. Drivers see these." multiple :required="$new" />

    <section class="section">
        <h2>Hours and rent</h2>
        <x-hours name="slots" legend="Hours the garage is open" :selected="$new ? [] : \App\Support\Hours::list($garage->slots)" hint="Each bay is one hour, so 08 means 08:00 to 09:00. Yellow means open." />
        <div class="columns">
            <x-field name="rent" label="Rent per hour (৳)" type="number" :value="$garage?->rent" min="10" max="20000" step="0.01" inputmode="decimal" required />
            <x-field name="payment_method" label="How you get paid" :value="$garage?->payment_method" :options="['BKash' => 'bKash', 'Bank' => 'Bank']" required />
            <x-field name="bank_details" label="Bank details" :value="$garage?->bank_details" hint="Bank name and account number" maxlength="255" optional />
        </div>
    </section>

    <section class="section">
        <h2>Proof of identity</h2>
        <p class="muted">Kept private. Drivers never see this section.</p>
        <div class="columns">
            <x-field name="nid" label="NID number" :value="$garage?->nid" maxlength="50" autocomplete="off" required />
            <x-field name="customer_id" label="Utility bill customer ID" :value="$garage?->utility_bill" maxlength="50" autocomplete="off" required />
            <x-field name="passport" label="Passport number" :value="$garage?->passport" maxlength="50" autocomplete="off" optional />
        </div>
        <div class="columns">
            <x-field name="nid_photo" label="{{ $new ? 'Photo of NID' : 'Replace NID photo' }}" type="file" accept="image/jpeg,image/png,image/webp" :required="$new" :optional="! $new" />
            <x-field name="bill_photo" label="{{ $new ? 'Photo of utility bill' : 'Replace bill photo' }}" type="file" accept="image/jpeg,image/png,image/webp" :required="$new" :optional="! $new" />
            <x-field name="passport_photo" label="{{ $new ? 'Photo of passport' : 'Replace passport photo' }}" type="file" accept="image/jpeg,image/png,image/webp" optional />
        </div>
    </section>

    <section class="section">
        <h2>Someone else we can call</h2>
        <div class="columns">
            <x-field name="alternate_person_name" label="Name" :value="$garage?->alt_name" maxlength="100" optional />
            <x-field name="alternate_person_phone" label="Phone" type="tel" :value="$garage?->alt_phone" maxlength="20" optional />
        </div>
    </section>
    <button class="button">{{ $new ? 'List this garage' : 'Save garage' }}</button>
</form>
