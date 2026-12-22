<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Support\AddressLookup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** S26 Part C Address look-up for the address box: a typed address (on Enter), suggestions while typing, or the phone's location. */
class AddressLookupController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['required_without:lat', 'nullable', 'string', 'min:4', 'max:200'],
            'lat' => ['required_without:q', 'nullable', 'numeric', 'between:-90,90'],
            'lon' => ['required_with:lat', 'nullable', 'numeric', 'between:-180,180'],
            'abroad' => ['nullable', 'boolean'],
        ]);
        $found = isset($data['lat'])
            ? AddressLookup::reverse((float) $data['lat'], (float) $data['lon'])
            : AddressLookup::search((string) $data['q'], $request->boolean('abroad') ? null : 'za');

        // S28 South African addresses only, unless this person may live abroad (investors).
        if ($found !== null && ! $request->boolean('abroad') && $found['country'] !== 'ZA') {
            return response()->json(['found' => false, 'outside' => true,
                'message' => 'Your location is outside South Africa. Sign-up needs a South African address, so type it in the box instead.']);
        }

        return response()->json($found === null
            ? ['found' => false, 'message' => 'We could not find that address. Type the details in the boxes below.']
            : ['found' => true, 'address' => $found]);
    }

    /** S28 Up to five South African addresses (any country for investors) while the person types. */
    public function suggest(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['required', 'string', 'min:3', 'max:120'], 'abroad' => ['nullable', 'boolean']]);

        return response()->json(['suggestions' => AddressLookup::suggest((string) $data['q'], ! $request->boolean('abroad'))]);
    }
}
