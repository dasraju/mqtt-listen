<?php

use App\Services\MqttLocationListener;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

Route::get('/', function () {
    return view('welcome');
});

// Example route to test MQTT connection
Route::get('/mqtt/test', function () {
    try {
        $mqtt = \PhpMqtt\Client\Facades\MQTT::connection();
        $mqtt->connect();
        
        return response()->json([
            'status' => 'success',
            'message' => 'Successfully connected to MQTT broker',
            'broker' => config('mqtt-client.connections.default.host'),
            'port' => config('mqtt-client.connections.default.port'),
        ]);
    } catch (\Exception $e) {
        return response()->json([
            'status' => 'error',
            'message' => $e->getMessage(),
        ], 500);
    } finally {
        if (isset($mqtt)) {
            $mqtt->disconnect();
        }
    }
});
