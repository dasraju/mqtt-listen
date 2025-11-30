<?php

namespace App\Services;

use PhpMqtt\Client\Facades\MQTT;
use Illuminate\Support\Facades\Log;

class MqttLocationListener
{
    protected $mqtt;
    protected $companyId;
    protected $topics = [];

    public function __construct(string $companyId = '68fdc5e7b4e65fe178cfc1ee')
    {
        $this->companyId = $companyId;
        $this->setupTopics();
    }

    /**
     * Setup the MQTT topics to subscribe to
     */
    protected function setupTopics(): void
    {
        // Subscribe to all location updates for the company
        // Pattern: company/{companyId}/+/+/location
        // Where + are wildcards for device/user identifiers
        $this->topics[] = "company/{$this->companyId}/+/+/location";
    }

    /**
     * Start listening to MQTT messages
     */
    public function listen(): void
    {
        try {
            Log::info('Starting MQTT listener...');
            
            $mqtt = MQTT::connection();
            
            Log::info('Connecting to MQTT broker...');
            $mqtt->connect(null, true);
            
            Log::info('Connected successfully!');
            
            foreach ($this->topics as $topic) {
                Log::info("Subscribing to topic: {$topic}");
                
                $mqtt->subscribe(
                    $topic,
                    function (string $receivedTopic, string $message) {
                        $this->handleMessage($receivedTopic, $message);
                    },
                    0 // QoS level
                );
            }
            
            Log::info('Subscribed to all topics. Listening for messages...');
            
            // Start the event loop to listen for messages
            $mqtt->loop(true);
            
        } catch (\Exception $e) {
            Log::error('MQTT Error: ' . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Handle incoming MQTT messages
     */
    protected function handleMessage(string $topic, string $message): void
    {
        try {
            Log::info("Received message on topic: {$topic}");
            Log::info("Message: {$message}");
            
            // Parse the message (assuming JSON format)
            $data = json_decode($message, true);
            
            if (json_last_error() === JSON_ERROR_NONE) {
                $this->processLocationData($topic, $data);
            } else {
                Log::warning("Failed to parse JSON message: {$message}");
            }
            
        } catch (\Exception $e) {
            Log::error('Error handling message: ' . $e->getMessage());
        }
    }

    /**
     * Process location data from MQTT message
     */
    protected function processLocationData(string $topic, array $data): void
    {
        // Extract information from the topic
        // Topic format: company/{companyId}/{identifier1}/{identifier2}/location
        $topicParts = explode('/', $topic);
        
        $locationInfo = [
            'company_id' => $topicParts[1] ?? null,
            'identifier_1' => $topicParts[2] ?? null,
            'identifier_2' => $topicParts[3] ?? null,
            'topic' => $topic,
            'data' => $data,
            'received_at' => now()->toIso8601String(),
        ];
        
        Log::info('Location data processed:', $locationInfo);
        
        // TODO: Add your custom logic here
        // Examples:
        // - Save to database
        // - Trigger events
        // - Update cache
        // - Send notifications
        // - Broadcast via WebSockets
        
        // Example: Fire an event
        // event(new LocationUpdated($locationInfo));
        
        // Example: Store in database
        // Location::create($locationInfo);
    }

    /**
     * Disconnect from MQTT broker
     */
    public function disconnect(): void
    {
        try {
            $mqtt = MQTT::connection();
            $mqtt->disconnect();
            Log::info('Disconnected from MQTT broker');
        } catch (\Exception $e) {
            Log::error('Error disconnecting: ' . $e->getMessage());
        }
    }
}
