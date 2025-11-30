<?php

namespace App\Services;

use WebSocket\Client;
use Illuminate\Support\Facades\Log;

class WebSocketMqttClient
{
    protected $client;
    protected $config;
    protected $isConnected = false;

    public function __construct()
    {
        $this->config = [
            'uri' => 'wss://mqtt.bmapsbd.com/mqtt',
            'username' => 'rilus',
            'password' => 'r1lu5',
            'clientId' => 'barikoi-maps_' . bin2hex(random_bytes(3)),
        ];
    }

    /**
     * Connect to MQTT broker via WebSocket
     */
    public function connect(): void
    {
        try {
            Log::info('Connecting to MQTT WebSocket broker...', [
                'uri' => $this->config['uri'],
                'clientId' => $this->config['clientId'],
            ]);

            $this->client = new Client($this->config['uri'], [
                'timeout' => 10,
                'headers' => [
                    'Sec-WebSocket-Protocol' => 'mqtt',
                ],
            ]);

            // Send MQTT CONNECT packet
            $this->sendConnect();
            
            // Wait for CONNACK
            $response = $this->client->receive();
            
            if ($this->isConnAck($response)) {
                $this->isConnected = true;
                Log::info('Successfully connected to MQTT broker');
            } else {
                throw new \Exception('Did not receive CONNACK from broker');
            }

        } catch (\Exception $e) {
            Log::error('Failed to connect to MQTT broker: ' . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Send MQTT CONNECT packet
     */
    protected function sendConnect(): void
    {
        $packet = $this->buildConnectPacket(
            $this->config['clientId'],
            $this->config['username'],
            $this->config['password']
        );
        
        $this->client->send($packet, 'binary');
        Log::debug('Sent MQTT CONNECT packet');
    }

    /**
     * Build MQTT CONNECT packet (MQTT 3.1.1)
     */
    protected function buildConnectPacket(string $clientId, string $username, string $password): string
    {
        $protocolName = 'MQTT';
        $protocolLevel = 0x04; // MQTT 3.1.1
        $connectFlags = 0x00;
        
        // Set username and password flags
        if ($username) {
            $connectFlags |= 0x80; // Username flag
        }
        if ($password) {
            $connectFlags |= 0x40; // Password flag
        }
        
        // Clean session flag (must be 0 for reconnect support)
        // $connectFlags |= 0x02;
        
        $keepAlive = 60; // 60 seconds
        
        // Build variable header
        $variableHeader = pack('n', strlen($protocolName)) . $protocolName;
        $variableHeader .= chr($protocolLevel);
        $variableHeader .= chr($connectFlags);
        $variableHeader .= pack('n', $keepAlive);
        
        // Build payload
        $payload = pack('n', strlen($clientId)) . $clientId;
        
        if ($username) {
            $payload .= pack('n', strlen($username)) . $username;
        }
        
        if ($password) {
            $payload .= pack('n', strlen($password)) . $password;
        }
        
        $remainingLength = strlen($variableHeader) + strlen($payload);
        
        // Build fixed header
        $fixedHeader = chr(0x10); // CONNECT packet type
        $fixedHeader .= $this->encodeRemainingLength($remainingLength);
        
        return $fixedHeader . $variableHeader . $payload;
    }

    /**
     * Subscribe to an MQTT topic
     */
    public function subscribe(string $topic, int $qos = 0): void
    {
        if (!$this->isConnected) {
            throw new \Exception('Not connected to MQTT broker');
        }

        Log::info("Subscribing to topic: {$topic}");
        
        $messageId = rand(1, 65535);
        $packet = $this->buildSubscribePacket($topic, $qos, $messageId);
        
        $this->client->send($packet, 'binary');
        
        // Wait for SUBACK
        $response = $this->client->receive();
        Log::debug('Received SUBACK', ['response' => bin2hex($response)]);
    }

    /**
     * Build MQTT SUBSCRIBE packet
     */
    protected function buildSubscribePacket(string $topic, int $qos, int $messageId): string
    {
        // Variable header
        $variableHeader = pack('n', $messageId);
        
        // Payload
        $payload = pack('n', strlen($topic)) . $topic;
        $payload .= chr($qos);
        
        $remainingLength = strlen($variableHeader) + strlen($payload);
        
        // Fixed header
        $fixedHeader = chr(0x82); // SUBSCRIBE packet type with QoS 1
        $fixedHeader .= $this->encodeRemainingLength($remainingLength);
        
        return $fixedHeader . $variableHeader . $payload;
    }

    /**
     * Listen for messages
     */
    public function listen(callable $callback): void
    {
        if (!$this->isConnected) {
            throw new \Exception('Not connected to MQTT broker');
        }

        Log::info('Listening for MQTT messages...');
        
        $lastPing = time();
        $pingInterval = 30; // Send ping every 30 seconds
        
        while (true) {
            try {
                // Send PINGREQ periodically
                if (time() - $lastPing > $pingInterval) {
                    $this->sendPing();
                    $lastPing = time();
                }
                
                // Receive message with timeout
                $message = $this->client->receive();
                
                if ($message) {
                    $this->handleMessage($message, $callback);
                }
                
            } catch (\WebSocket\ConnectionException $e) {
                // Connection closed or lost
                Log::error('WebSocket connection error: ' . $e->getMessage());
                throw $e;
            } catch (\Exception $e) {
                $errorMsg = $e->getMessage();
                
                // Handle known recoverable errors
                if (str_contains($errorMsg, 'Empty read')) {
                    // Timeout, continue
                    usleep(100000); // 100ms
                    continue;
                }
                
                if (str_contains($errorMsg, 'Bad opcode')) {
                    // Unknown WebSocket frame type - log and continue
                    Log::warning('Ignoring unknown WebSocket frame: ' . $errorMsg);
                    usleep(100000); // 100ms
                    continue;
                }
                
                // For other errors, log and rethrow
                Log::error('Error in listen loop: ' . $errorMsg);
                throw $e;
            }
        }
    }

    /**
     * Handle incoming MQTT message
     */
    protected function handleMessage(string $message, callable $callback): void
    {
        if (strlen($message) < 1) {
            return;
        }
        
        $packetType = ord($message[0]) >> 4;
        
        switch ($packetType) {
            case 3: // PUBLISH
                $this->handlePublish($message, $callback);
                break;
            case 13: // PINGRESP
                Log::debug('Received PINGRESP');
                break;
            default:
                Log::debug('Received packet type: ' . $packetType, ['data' => bin2hex($message)]);
        }
    }

    /**
     * Handle PUBLISH packet
     */
    protected function handlePublish(string $packet, callable $callback): void
    {
        $pos = 1;
        
        // Parse remaining length
        list($remainingLength, $pos) = $this->decodeRemainingLength($packet, $pos);
        
        // Parse topic
        $topicLength = unpack('n', substr($packet, $pos, 2))[1];
        $pos += 2;
        $topic = substr($packet, $pos, $topicLength);
        $pos += $topicLength;
        
        // Get QoS from fixed header
        $qos = (ord($packet[0]) & 0x06) >> 1;
        
        // If QoS > 0, skip message ID
        if ($qos > 0) {
            $pos += 2;
        }
        
        // Get message payload
        $message = substr($packet, $pos);
        
        Log::info("Received PUBLISH", ['topic' => $topic, 'message' => $message]);
        
        // Call the callback
        $callback($topic, $message);
    }

    /**
     * Send MQTT PINGREQ
     */
    protected function sendPing(): void
    {
        $packet = chr(0xC0) . chr(0x00);
        $this->client->send($packet, 'binary');
        Log::debug('Sent PINGREQ');
    }

    /**
     * Check if response is CONNACK
     */
    protected function isConnAck(string $response): bool
    {
        return strlen($response) >= 2 && ord($response[0]) == 0x20;
    }

    /**
     * Encode remaining length for MQTT packet
     */
    protected function encodeRemainingLength(int $length): string
    {
        $encoded = '';
        do {
            $digit = $length % 128;
            $length = floor($length / 128);
            if ($length > 0) {
                $digit |= 0x80;
            }
            $encoded .= chr($digit);
        } while ($length > 0);
        
        return $encoded;
    }

    /**
     * Decode remaining length from MQTT packet
     */
    protected function decodeRemainingLength(string $packet, int $pos): array
    {
        $multiplier = 1;
        $value = 0;
        
        do {
            $digit = ord($packet[$pos++]);
            $value += ($digit & 127) * $multiplier;
            $multiplier *= 128;
        } while (($digit & 128) != 0);
        
        return [$value, $pos];
    }

    /**
     * Disconnect from broker
     */
    public function disconnect(): void
    {
        if ($this->isConnected) {
            // Send DISCONNECT packet
            $packet = chr(0xE0) . chr(0x00);
            $this->client->send($packet, 'binary');
            $this->client->close();
            $this->isConnected = false;
            Log::info('Disconnected from MQTT broker');
        }
    }
}
