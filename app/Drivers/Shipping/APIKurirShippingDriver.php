<?php

declare(strict_types=1);

namespace App\Drivers\Shipping;

use App\Data\CartData;
use App\Data\RegionData;
use App\Data\ShippingData;
use App\Data\ShippingServiceData;
use Illuminate\Support\Facades\Http;
use Spatie\LaravelData\DataCollection;
use App\Contract\ShippingDriverInterface;

class APIKurirShippingDriver implements ShippingDriverInterface
{
    public readonly string $driver;

    public function __construct()
    {
        $this->driver = 'apikurir';
    }

    /** @return DataCollection<ShippingServiceData> */
    public function getService(): DataCollection
    {
        return ShippingServiceData::collect([
            [
                'driver'    => $this->driver,
                'code'      => 'jne-reguler',
                'courier'   => 'JNE',
                'service'   => 'Regular'
            ],
            [
                'driver'    => $this->driver,
                'code'      => 'jne-same-day',
                'courier'   => 'JNE',
                'service'   => 'Same Day'
            ],
            [
                'driver'    => $this->driver,
                'code'      => 'ninja-express-regular',
                'courier'   => 'Ninja Xpress',
                'service'   => 'Regular'
            ],
        ], DataCollection::class);
    }

    public function getRate(
        RegionData $origin,
        RegionData $destination,
        CartData $cart,
        ShippingServiceData $shipping_service
    ): ?ShippingData {
        $response = Http::withBasicAuth(
            config('shipping.api_kurir.username'),
            config('shipping.api_kurir.password')
        )->post('https://sandbox.apikurir.id/shipments/v1/open-api/rates', [
            'isUseInsurance'   => true,
            'isPickup'         => true,
            'isCod'            => false,
            'weight'           => $cart->total_weight,
            'packagePrice'     => $cart->total,
            // 'origin'           => ['postalCode' => $origin->postal_code],
            'origin'           => ['postalCode' => config('shipping.shipping_origin_code')],
            'destination'      => ['postalCode' => $destination->postal_code],
            'logistics'        => [$shipping_service->courier],
            'services'         => [$shipping_service->service]
        ]);
        $data = $response->collect('data')->flatten(1)->values()->first();

        if (empty($data)) {
            return null;
        }

        $est = data_get($data, 'minDuration') . ' - ' . data_get($data, 'maxDuration') . ' ' . data_get($data, 'durationType');

        return new ShippingData(
            $this->driver,
            $shipping_service->courier,
            $shipping_service->service,
            $est,
            data_get($data, 'price'),
            data_get($data, 'weight'),
            $origin,
            $destination,
            data_get($data, 'logoUrl')
        );
    }
}

// public function getRate(
//     RegionData $origin,
//     RegionData $destination,
//     CartData $cart,
//     ShippingServiceData $shipping_service
// ): ?ShippingData {
//     // Guard minimal (tetap kecil, gak ngerombak)
//     if (empty($origin->postal_code) || empty($destination->postal_code)) {
//         return null;
//     }

//     // --- (1) MAP SERVICE NAME -> CODE (MINIMAL) ---
//     $courier = $shipping_service->courier;
//     $service = $shipping_service->service;

//     // JNE biasanya pakai REG / YES / SDS (tergantung vendor)
//     if ($courier === 'JNE') {
//         if (strcasecmp($service, 'Regular') === 0) $service = 'REG';
//         if (strcasecmp($service, 'Same Day') === 0) $service = 'SDS'; // atau 'YES' kalau sandbox minta YES
//     }
//     // Ninja Xpress kadang pakai 'REG' / 'STANDARD' / 'Regular'
//     if ($courier === 'Ninja Xpress' && strcasecmp($service, 'Regular') === 0) {
//         $service = 'REG';
//     }

//     try {
//         $response = Http::withBasicAuth(
//             config('shipping.api_kurir.username'),
//             config('shipping.api_kurir.password')
//         )->post('https://sandbox.apikurir.id/shipments/v1/open-api/rates', [
//             "isUseInsurance" => true,
//             "isPickup" => true,
//             "isCod" => false,
//             "weight" => 500,
//             "packagePrice" => 500000,
//             "origin" => ["postalCode" => "40124"],
//             "destination" => ["postalCode" => "46465"],
//             "logistics" => ["JNE"],
//             "services" => ["REG"],
//         ]);

//         dd($response->json());

//         if ($response->failed()) {
//             logger()->warning('APIKurir rates FAILED', [
//                 'status'  => $response->status(),
//                 'svc'     => $courier . '|' . $service,
//                 'origin'  => $origin->postal_code,
//                 'dest'    => $destination->postal_code,
//                 'weight'  => $cart->total_weight,
//                 'snippet' => mb_substr($response->body(), 0, 200),
//             ]);
//             return null;
//         }

//         $data = $response->collect('data')->flatten(1)->values()->first();

//         if (empty($data)) {
//             logger()->info('APIKurir rates EMPTY', [
//                 'svc'    => $courier . '|' . $service,
//                 'origin' => $origin->postal_code,
//                 'dest'   => $destination->postal_code,
//             ]);
//             return null;
//         }

//         $est = data_get($data, 'minDuration') . ' - ' . data_get($data, 'maxDuration') . ' ' . data_get($data, 'durationType');

//         return new ShippingData(
//             $this->driver,
//             $shipping_service->courier,
//             $shipping_service->service, // label tetap pakai yang “ramah” di UI
//             $est,
//             data_get($data, 'price'),
//             data_get($data, 'weight'),
//             $origin,
//             $destination,
//             data_get($data, 'logoUrl')
//         );
//     } catch (\Throwable $e) {
//         logger()->warning('APIKurir rates EXCEPTION', [
//             'message' => $e->getMessage(),
//             'svc'     => $courier . '|' . $service,
//         ]);
//         return null;
//     }
// }




    // public function getRate(
    //     RegionData $origin,
    //     RegionData $destination,
    //     CartData $cart,
    //     ShippingServiceData $shipping_service
    // ): ?ShippingData {
    //     // 1) Circuit breaker: kalau baru saja gagal, langsung skip
    //     if (Cache::get('apikurir_down', false) === true) {
    //         return null;
    //     }

    //     $payload = [
    //         'isUseInsurance' => true,
    //         'isPickup'       => true,
    //         'isCod'          => false,
    //         'weight'         => max(1, (int) $cart->total_weight),  // jangan 0
    //         'packagePrice'   => (int) $cart->total,
    //         'origin'         => ['postalCode' => $origin->postal_code],
    //         'destination'    => ['postalCode' => $destination->postal_code],
    //         'logistics'      => [(string) $shipping_service->courier], // harus array
    //         'services'       => [(string) $shipping_service->service], // harus array
    //     ];

    //     try {
    //         // 2) Fail-fast: koneksi 1s, total 2s, IPv4, HTTP/1.1, tanpa retry
    //         $resp = Http::asJson()->acceptJson()
    //             ->timeout(2)->connectTimeout(1)
    //             ->withBasicAuth(
    //                 config('shipping.api_kurir.username'),
    //                 config('shipping.api_kurir.password')
    //             )
    //             ->withOptions([
    //                 'http_errors' => false,
    //                 'version'     => CURL_HTTP_VERSION_1_1,
    //                 'curl'        => [
    //                     CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
    //                 ],
    //             ])
    //             ->post('https://sandbox.apikurir.id/shipments/v1/open-api/rates', $payload);

    //         // 3) Kalau tidak sukses (timeout/401/5xx/dll) → set breaker, skip
    //         if (!$resp->successful()) {
    //             Cache::put('apikurir_down', true, 60); // skip 60 detik ke depan
    //             return null;
    //         }

    //         // 4) Ambil entri pertama dari semua kategori (regular/express/...)
    //         $data = $resp->collect('data')->flatten(1)->first();
    //         if (!$data) {
    //             return null;
    //         }

    //         $est = trim(
    //             (string) data_get($data, 'minDuration') . ' - ' .
    //                 (string) data_get($data, 'maxDuration') . ' ' .
    //                 (string) data_get($data, 'durationType')
    //         );

    //         // sukses → buka kembali breaker
    //         Cache::forget('apikurir_down');

    //         return new ShippingData(
    //             $this->driver,
    //             $shipping_service->courier,
    //             $shipping_service->service,
    //             $est,
    //             (float) data_get($data, 'price'),
    //             (int)   data_get($data, 'weight'),
    //             $origin,
    //             $destination,
    //             (string) data_get($data, 'logoUrl')
    //         );
    //     } catch (\Throwable $e) {
    //         // koneksi error → set breaker dan diam
    //         Cache::put('apikurir_down', true, 60);
    //         return null;
    //     }
    // }
