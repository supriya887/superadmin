<?php

namespace App\Http\Controllers\SuperAdmin\Crm\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class LocationController extends Controller
{
    /**
     * Single location API (country → state → city), same map as CRM web.
     *
     * GET|POST /api/crm/locations
     * - (none)                  → countries
     * - ?country=India          → states for country
     * - ?country=&state=        → cities for state
     * - ?country=&state=&city=  → validate cascade (+ normalized labels)
     */
    public function index(Request $request)
    {
        $country = trim((string) $request->input('country', ''));
        $state = trim((string) $request->input('state', ''));
        $city = trim((string) $request->input('city', ''));
        $map = $this->locations();

        // 1) No country → countries list
        if ($country === '') {
            return response()->json([
                'success' => true,
                'message' => 'Countries fetched successfully.',
                'data' => [
                    'level' => 'countries',
                    'countries' => array_keys($map),
                ],
            ]);
        }

        $matchedCountry = $this->matchCountryKey($country, $map);
        if ($matchedCountry === null) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid country. Choose from the countries list.',
                'data' => [
                    'level' => 'countries',
                    'valid' => false,
                    'countries' => array_keys($map),
                ],
            ], 422);
        }

        $states = array_keys($map[$matchedCountry]);

        // 2) Country only → states
        if ($state === '') {
            return response()->json([
                'success' => true,
                'message' => 'States fetched successfully.',
                'data' => [
                    'level' => 'states',
                    'valid' => true,
                    'country' => $matchedCountry,
                    'states' => $states,
                ],
            ]);
        }

        $matchedState = $this->matchStateKey($state, $map[$matchedCountry]);
        if ($matchedState === null) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid state for the selected country.',
                'data' => [
                    'level' => 'states',
                    'valid' => false,
                    'country' => $matchedCountry,
                    'states' => $states,
                ],
            ], 422);
        }

        $cities = $map[$matchedCountry][$matchedState];

        // 3) Country + state → cities
        if ($city === '') {
            return response()->json([
                'success' => true,
                'message' => 'Cities fetched successfully.',
                'data' => [
                    'level' => 'cities',
                    'valid' => true,
                    'country' => $matchedCountry,
                    'state' => $matchedState,
                    'cities' => $cities,
                ],
            ]);
        }

        // 4) Country + state + city → validate
        $matchedCity = $this->matchCityValue($city, $cities);
        if ($matchedCity === null) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid city for the selected state.',
                'data' => [
                    'level' => 'cities',
                    'valid' => false,
                    'country' => $matchedCountry,
                    'state' => $matchedState,
                    'cities' => $cities,
                ],
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Country, state and city are valid.',
            'data' => [
                'level' => 'validated',
                'valid' => true,
                'country' => $matchedCountry,
                'state' => $matchedState,
                'city' => $matchedCity,
            ],
        ]);
    }

    /**
     * Used by lead/quotation store to normalize & validate cascade.
     *
     * @return array{valid: bool, message: string, country: ?string, state: ?string, city: ?string, states?: array, cities?: array, countries?: array}
     */
    public function checkLocation(string $country, ?string $state = null, ?string $city = null): array
    {
        $locations = $this->locations();
        $matchedCountry = $this->matchCountryKey($country, $locations);

        if ($matchedCountry === null) {
            return [
                'valid' => false,
                'message' => 'Invalid country. Choose from the countries list.',
                'country' => null,
                'state' => null,
                'city' => null,
                'countries' => array_keys($locations),
            ];
        }

        $states = array_keys($locations[$matchedCountry]);
        if ($state === null || $state === '') {
            return [
                'valid' => true,
                'message' => 'Country is valid.',
                'country' => $matchedCountry,
                'state' => null,
                'city' => null,
                'states' => $states,
            ];
        }

        $matchedState = $this->matchStateKey($state, $locations[$matchedCountry]);
        if ($matchedState === null) {
            return [
                'valid' => false,
                'message' => 'Invalid state for the selected country.',
                'country' => $matchedCountry,
                'state' => null,
                'city' => null,
                'states' => $states,
            ];
        }

        $cities = $locations[$matchedCountry][$matchedState];
        if ($city === null || $city === '') {
            return [
                'valid' => true,
                'message' => 'Country and state are valid.',
                'country' => $matchedCountry,
                'state' => $matchedState,
                'city' => null,
                'cities' => $cities,
            ];
        }

        $matchedCity = $this->matchCityValue($city, $cities);
        if ($matchedCity === null) {
            return [
                'valid' => false,
                'message' => 'Invalid city for the selected state.',
                'country' => $matchedCountry,
                'state' => $matchedState,
                'city' => null,
                'cities' => $cities,
            ];
        }

        return [
            'valid' => true,
            'message' => 'Country, state and city are valid.',
            'country' => $matchedCountry,
            'state' => $matchedState,
            'city' => $matchedCity,
        ];
    }

    /** Same location map as CRM web leads create form. */
    public function locations(): array
    {
        return [
            'India' => [
                'Andhra Pradesh' => ['Visakhapatnam', 'Vijayawada', 'Guntur'],
                'Delhi' => ['New Delhi', 'Dwarka', 'Rohini'],
                'Goa' => ['Panaji', 'Margao', 'Vasco'],
                'Gujarat' => ['Ahmedabad', 'Surat', 'Vadodara', 'Rajkot'],
                'Haryana' => ['Gurugram', 'Faridabad', 'Panipat'],
                'Karnataka' => ['Bengaluru', 'Mysuru', 'Mangaluru'],
                'Kerala' => ['Kochi', 'Thiruvananthapuram', 'Kozhikode'],
                'Madhya Pradesh' => ['Bhopal', 'Indore', 'Jabalpur'],
                'Maharashtra' => ['Mumbai', 'Pune', 'Nagpur', 'Nashik', 'Thane'],
                'Punjab' => ['Ludhiana', 'Amritsar', 'Chandigarh'],
                'Rajasthan' => ['Jaipur', 'Udaipur', 'Jodhpur'],
                'Tamil Nadu' => ['Chennai', 'Coimbatore', 'Madurai'],
                'Telangana' => ['Hyderabad', 'Warangal', 'Nizamabad'],
                'Uttar Pradesh' => ['Lucknow', 'Noida', 'Kanpur', 'Varanasi'],
                'West Bengal' => ['Kolkata', 'Howrah', 'Durgapur'],
            ],
            'United Arab Emirates' => [
                'Dubai' => ['Dubai', 'Deira', 'Jebel Ali'],
                'Abu Dhabi' => ['Abu Dhabi', 'Al Ain'],
                'Sharjah' => ['Sharjah'],
            ],
            'United States' => [
                'California' => ['Los Angeles', 'San Francisco', 'San Diego'],
                'New York' => ['New York', 'Buffalo'],
                'Texas' => ['Houston', 'Dallas', 'Austin'],
            ],
            'United Kingdom' => [
                'England' => ['London', 'Manchester', 'Birmingham'],
                'Scotland' => ['Edinburgh', 'Glasgow'],
                'Wales' => ['Cardiff'],
            ],
        ];
    }

    protected function matchCountryKey(string $country, array $locations): ?string
    {
        $country = trim($country);
        if ($country === '') {
            return null;
        }
        if (isset($locations[$country])) {
            return $country;
        }
        $lower = strtolower($country);
        foreach (array_keys($locations) as $key) {
            if (strtolower($key) === $lower) {
                return $key;
            }
        }

        return null;
    }

    protected function matchStateKey(string $state, array $states): ?string
    {
        $state = trim($state);
        if ($state === '') {
            return null;
        }
        if (isset($states[$state])) {
            return $state;
        }
        $lower = strtolower($state);
        foreach (array_keys($states) as $key) {
            if (strtolower($key) === $lower) {
                return $key;
            }
        }

        return null;
    }

    protected function matchCityValue(string $city, array $cities): ?string
    {
        $city = trim($city);
        if ($city === '') {
            return null;
        }
        foreach ($cities as $value) {
            if (strcasecmp((string) $value, $city) === 0) {
                return (string) $value;
            }
        }

        return null;
    }
}
