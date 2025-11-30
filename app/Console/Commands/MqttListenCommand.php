<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\MqttLocationListener;

class MqttListenCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'mqtt:listen {companyId?}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Listen to MQTT location messages';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $companyId = $this->argument('companyId') ?? '68fdc5e7b4e65fe178cfc1ee';
        
        $this->info("Starting MQTT WebSocket listener for company: {$companyId}");
        $this->info('Press Ctrl+C to stop listening...');
        
        $client = new \App\Services\WebSocketMqttClient();
        
        // Handle graceful shutdown
        pcntl_async_signals(true);
        pcntl_signal(SIGTERM, function () use ($client) {
            $this->info("\nReceived SIGTERM, disconnecting...");
            $client->disconnect();
            exit(0);
        });
        
        pcntl_signal(SIGINT, function () use ($client) {
            $this->info("\nReceived SIGINT, disconnecting...");
            $client->disconnect();
            exit(0);
        });
        
        try {
            // Connect to broker
            $client->connect();
            
            // Subscribe to topic
            $topic = "company/{$companyId}/+/+/location";
            $client->subscribe($topic);
            
            $this->info("Subscribed to: {$topic}");
            $this->info("Listening for messages...");
            
            // Listen for messages
            $client->listen(function($topic, $message) {
                $this->info("📍 [{$topic}] {$message}");
                
                // Process the message
                try {
                    $data = json_decode($message, true);
                    if ($data) {
                        // You can add custom processing here
                        \Log::info('Location update received', [
                            'topic' => $topic,
                            'data' => $data,
                        ]);
                    }
                } catch (\Exception $e) {
                    \Log::error('Error processing message: ' . $e->getMessage());
                }
            });
            
        } catch (\Exception $e) {
            $this->error('Error: ' . $e->getMessage());
            return Command::FAILURE;
        }
        
        return Command::SUCCESS;
    }
}
