<?php

namespace App\Http\Requests;

use App\Support\Photos;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveParkingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Routes check the role; EditParkingController checks who owns the garage.
    }

    public function rules(): array
    {
        $division = is_string($this->division) ? $this->division : '';
        $document = [$this->routeIs('register-parking') ? 'required' : 'nullable', 'image', 'max:5120'];

        return [
            'division' => ['required', Rule::in(array_keys(config('parkit.divisions')))],
            'area' => ['required', Rule::in(array_keys(config('parkit.areas_by_division')[$division] ?? config('parkit.areas')))],
            'address' => 'nullable|string|max:500',
            'cc_camera' => 'required|in:0,1',
            'guard' => 'required|in:0,1',
            'indoor' => 'required|in:indoor,outdoor',
            'slots' => 'required|array',
            'slots.*' => 'integer|between:0,23',
            'place_type' => ['required', Rule::in(array_keys(config('parkit.place_types')))],
            'rent' => 'required|numeric|decimal:0,2|min:10|max:20000', // The gateway refuses totals under 10 or over 500,000 taka, and a day has 24 hours.
            'nid' => 'required|string|max:50',
            'customer_id' => 'required|string|max:50',
            'passport' => 'nullable|string|max:50',
            'nid_photo' => $document,
            'bill_photo' => $document,
            'passport_photo' => 'nullable|image|max:5120',
            'garage_photos' => 'nullable|array|max:8',
            'garage_photos.*' => 'image|max:5120',
            'payment_method' => 'required|in:BKash,Bank',
            'bank_details' => 'nullable|string|max:255',
            'alternate_person_name' => 'nullable|string|max:100',
            'alternate_person_phone' => 'nullable|string|max:20',
        ];
    }

    public function messages(): array
    {
        return [
            'area.in' => 'Choose an area in the division above.',
            'slots.required' => 'Choose at least one hour when the garage is open.',
            'nid_photo.required' => 'Add a photo of your NID.',
            'bill_photo.required' => 'Add a photo of a utility bill.',
        ];
    }

    /** The validated form as parking_details columns. Stores any uploaded files. */
    public function columns(array $currentPhotos = []): array
    {
        $hours = array_values(array_unique(array_map('intval', $this->validated('slots'))));
        sort($hours);

        foreach ($this->file('garage_photos', []) as $photo) {
            $currentPhotos[] = Photos::store($photo, 'garage_photos');
        }

        $columns = [
            'rent' => $this->validated('rent'),
            'parking_type' => $this->validated('place_type'),
            'area' => $this->validated('area'),
            'division' => $this->validated('division'),
            'location' => $this->validated('address') ?? '',
            'camera' => (bool) $this->validated('cc_camera'),
            'guard' => (bool) $this->validated('guard'),
            'indoor' => $this->validated('indoor'),
            'slots' => json_encode($hours),
            'nid' => $this->validated('nid'),
            'utility_bill' => $this->validated('customer_id'),
            'passport' => $this->validated('passport'),
            'alt_name' => $this->validated('alternate_person_name'),
            'alt_phone' => $this->validated('alternate_person_phone'),
            'payment_method' => $this->validated('payment_method'),
            'bank_details' => $this->validated('bank_details'),
            'images' => $currentPhotos ? json_encode($currentPhotos) : null,
            'updated_at' => now(),
        ];

        foreach (['nid_photo', 'bill_photo', 'passport_photo'] as $document) {
            if ($this->hasFile($document)) {
                $columns[$document.'_url'] = null;
                $columns[$document] = Photos::store($this->file($document), $document, private: true);
            }
        }

        return $columns;
    }
}
