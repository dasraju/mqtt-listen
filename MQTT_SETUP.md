# MQTT WebSocket Listener for Laravel

This Laravel application listens to MQTT messages from the Barikoi Maps MQTT broker using WebSocket protocol.

## Overview

The Barikoi MQTT broker uses **MQTT over WebSockets (WSS)**, not standard MQTT over TCP. This implementation includes a custom WebSocket-based MQTT client that properly handles the WSS protocol.

## Configuration

Connection settings are configured in the `WebSocketMqttClient` service:

- **Broker URI**: `wss://mqtt.bmapsbd.com/mqtt`
- **Port**: 443 (WSS standard port)
- **Protocol**: MQTT 3.1.1 over WebSockets
- **Username**: `rilus`
- **Password**: `r1lu5`
- **Topic Pattern**: `company/68fdc5e7b4e65fe178cfc1ee/+/+/location`

## Architecture

### Components

1. **[WebSocketMqttClient.php](app/Services/WebSocketMqttClient.php)** - Custom MQTT client that:
   - Connects via WebSocket to the broker
   - Manually builds MQTT 3.1.1 protocol packets
   - Handles CONNECT, SUBSCRIBE, PUBLISH, and PING messages
   - Processes incoming location data
   - Provides error handling for WebSocket frames

2. **[MqttListenCommand.php](app/Console/Commands/MqttListenCommand.php)** - Artisan command:
   - Runs as `php artisan mqtt:listen`
   - Manages the WebSocket client lifecycle
   - Handles graceful shutdown with Ctrl+C
   - Displays and logs all location updates

3. **Dependencies**:
   - `textalk/websocket` - WebSocket client library

## Usage

### Start the Listener

```bash
php artisan mqtt:listen
```

Or specify a custom company ID:

```bash
php artisan mqtt:listen your_company_id
```

### Console Output

When running, you'll see real-time location updates:

```
Starting MQTT WebSocket listener for company: 68fdc5e7b4e65fe178cfc1ee
Press Ctrl+C to stop listening...
Subscribed to: company/68fdc5e7b4e65fe178cfc1ee/+/+/location
Listening for messages...
📍 [company/.../location] {"latitude":23.7830783,"longitude":90.4262867,...}
📍 [company/.../location] {"latitude":22.6583667,"longitude":92.19352,...}
```

### Stop the Listener

Press **Ctrl+C** to gracefully disconnect and stop.

## Message Format

Each location message contains:

```json
{
  "latitude": 23.7830783,
  "longitude": 90.4262867,
  "gpx_time": 1764514829895,
  "user_id": "6913f87c583de28ebaefd068",
  "company_id": "68fdc5e7b4e65fe178cfc1ee",
  "speed": 0.007737390231341124,
  "bearing": 0,
  "altitude": -42.500003814697266,
  "accuracy": 5.099999904632568
}
```

**Fields:**
- `latitude` - GPS latitude coordinate
- `longitude` - GPS longitude coordinate
- `gpx_time` - Timestamp in milliseconds
- `user_id` - Unique user/device identifier
- `company_id` - Company identifier
- `speed` - Speed in meters/second
- `bearing` - Direction in degrees (0-360)
- `altitude` - Altitude in meters
- `accuracy` - GPS accuracy in meters

## Logs

All messages are logged to `storage/logs/laravel.log`:

```
[2025-11-30 15:00:30] local.INFO: Received PUBLISH {
  "topic":"company/68fdc5e7b4e65fe178cfc1ee/.../location",
  "message":"..."
}
[2025-11-30 15:00:30] local.INFO: Location update received {
  "topic":"...",
  "data":{...}
}
```

View logs in real-time:

```bash
tail -f storage/logs/laravel.log
```

## Customizing Message Processing

Edit the callback in `app/Console/Commands/MqttListenCommand.php`:

```php
$client->listen(function($topic, $message) {
    // Parse JSON
    $data = json_decode($message, true);
    
    // YOUR CUSTOM LOGIC HERE:
    
    // Example 1: Save to database
    // Location::create([
    //     'user_id' => $data['user_id'],
    //     'latitude' => $data['latitude'],
    //     'longitude' => $data['longitude'],
    //     'timestamp' => $data['gpx_time'],
    // ]);
    
    // Example 2: Broadcast via WebSockets
    // broadcast(new LocationUpdated($data));
    
    // Example 3: Update cache
    // Cache::put("location:{$data['user_id']}", $data, 300);
    
    // Example 4: Trigger alerts
    // if ($data['speed'] > 100) {
    //     event(new SpeedingAlert($data));
    // }
});
```

## Running in Production

### Option 1: Supervisor (Recommended)

Create `/etc/supervisor/conf.d/mqtt-listener.conf`:

```ini
[program:mqtt-listener]
process_name=%(program_name)s
command=php /path/to/laravel-mqtt/artisan mqtt:listen
autostart=true
autorestart=true
user=www-data
numprocs=1
redirect_stderr=true
stdout_logfile=/path/to/laravel-mqtt/storage/logs/mqtt-listener.log
stopwaitsecs=10
```

Start the service:

```bash
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl start mqtt-listener
```

Manage the service:

```bash
# Check status
sudo supervisorctl status mqtt-listener

# Stop
sudo supervisorctl stop mqtt-listener

# Restart
sudo supervisorctl restart mqtt-listener

# View logs
sudo supervisorctl tail -f mqtt-listener
```

### Option 2: systemd

Create `/etc/systemd/system/mqtt-listener.service`:

```ini
[Unit]
Description=MQTT Location Listener
After=network.target

[Service]
Type=simple
User=www-data
WorkingDirectory=/path/to/laravel-mqtt
ExecStart=/usr/bin/php artisan mqtt:listen
Restart=always
RestartSec=10

[Install]
WantedBy=multi-user.target
```

Enable and start:

```bash
sudo systemctl daemon-reload
sudo systemctl enable mqtt-listener
sudo systemctl start mqtt-listener
```

Manage the service:

```bash
# Check status
sudo systemctl status mqtt-listener

# View logs
sudo journalctl -u mqtt-listener -f

# Restart
sudo systemctl restart mqtt-listener
```

## Topic Pattern

The listener subscribes to: `company/{companyId}/+/+/location`

Where:
- `{companyId}` - Your company identifier (default: `68fdc5e7b4e65fe178cfc1ee`)
- `+` - Wildcard matching any single topic level
- `location` - Message type

**Example matching topics:**
- `company/68fdc5e7b4e65fe178cfc1ee/device123/user456/location` ✅
- `company/68fdc5e7b4e65fe178cfc1ee/vehicle/driver/location` ✅
- `company/68fdc5e7b4e65fe178cfc1ee/abc/xyz/location` ✅

## Technical Details

### How It Works

1. **WebSocket Connection**: Opens WSS connection with `Sec-WebSocket-Protocol: mqtt` header
2. **MQTT Handshake**: Sends CONNECT packet with authentication credentials
3. **Acknowledgment**: Waits for CONNACK from broker
4. **Subscription**: Sends SUBSCRIBE packet for the location topic
5. **Event Loop**: Continuously receives and processes PUBLISH messages
6. **Keep-Alive**: Sends PINGREQ every 30 seconds to maintain connection
7. **Packet Parsing**: Manually decodes MQTT 3.1.1 protocol packets
8. **Message Extraction**: Extracts topic and payload from PUBLISH packets
9. **Callback Execution**: Invokes user-defined callback with message data

### MQTT Protocol

This implementation follows the **MQTT 3.1.1** specification:
- Fixed header with packet type and remaining length
- Variable header with protocol-specific fields
- Payload with message content

### Error Handling

The client handles:
- Connection timeouts
- WebSocket frame errors (opcodes)
- JSON parsing errors
- Network interruptions
- Graceful shutdown signals (SIGINT, SIGTERM)

## Troubleshooting

### Check if listener is running

```bash
ps aux | grep mqtt:listen
```

### View recent logs

```bash
tail -100 storage/logs/laravel.log | grep -i mqtt
```

### Test connection manually

```bash
php artisan tinker
```

```php
$client = new \App\Services\WebSocketMqttClient();
$client->connect();
echo "Connected successfully!\n";
$client->disconnect();
```

### Common Issues

**"Connection timed out"**
- Check internet connection
- Verify broker URL is accessible
- Check if port 443 is open

**"Bad opcode in websocket frame"**
- This is normal during disconnect
- The client handles these gracefully
- Only appears when stopping the listener

**"No messages received"**
- Verify the topic pattern is correct
- Check if there are active devices publishing
- Ensure company ID matches your account

**"Error in listen loop"**
-Check Laravel logs for details
- Verify broker credentials are correct
- Ensure WebSocket library is installed

## Files Reference

- **Client Implementation**: `app/Services/WebSocketMqttClient.php`
- **Artisan Command**: `app/Console/Commands/MqttListenCommand.php`
- **Event Class**: `app/Events/LocationUpdated.php`
- **Configuration**: Hardcoded in WebSocketMqttClient (can be moved to config)
- **Logs**: `storage/logs/laravel.log`

## Environment Variables

Currently credentials are hardcoded in the service. To use environment variables, update `.env`:

```env
MQTT_WSS_URI=wss://mqtt.bmapsbd.com/mqtt
MQTT_USERNAME=rilus
MQTT_PASSWORD=r1lu5
MQTT_COMPANY_ID=68fdc5e7b4e65fe178cfc1ee
```

Then modify `WebSocketMqttClient.php` constructor:

```php
public function __construct()
{
    $this->config = [
        'uri' => env('MQTT_WSS_URI', 'wss://mqtt.bmapsbd.com/mqtt'),
        'username' => env('MQTT_USERNAME', 'rilus'),
        'password' => env('MQTT_PASSWORD', 'r1lu5'),
        'clientId' => 'barikoi-maps_' . bin2hex(random_bytes(3)),
    ];
}
```

## Performance

The listener is lightweight and efficient:
- Low CPU usage (event-driven)
- Minimal memory footprint
- Handles hundreds of messages per second
- Automatic reconnection on disconnect
- Graceful error recovery

## Security Notes

1. **Credentials**: Store credentials in `.env`, not in code
2. **Firewall**: Ensure port 443 outbound is allowed
3. **Permissions**: Run as non-root user (www-data)
4. **Logs**: Rotate logs to prevent disk space issues
5. **Updates**: Keep dependencies updated for security patches

<!-- MQTT_HOST=mqtt.bmapsbd.com
MQTT_PORT=443
MQTT_AUTH_USERNAME=rilus
MQTT_AUTH_PASSWORD=r1lu5
MQTT_TLS_ENABLED=true
MQTT_TLS_ALLOW_SELF_SIGNED_CERT=true
MQTT_TLS_VERIFY_PEER=false
MQTT_AUTO_RECONNECT_ENABLED=true -->