<?php

namespace Database\Factories;

use App\Enums\WebhookEvent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Webhook>
 */
class WebhookFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(2, true).' Hook',
            'url' => 'https://sync.example.com/hooks/'.fake()->slug(),
            'secret' => 'webhook-secret-'.fake()->slug(),
            'events' => array_map(fn (WebhookEvent $event) => $event->value, WebhookEvent::cases()),
            'enabled' => true,
        ];
    }

    /**
     * @param  array<int, WebhookEvent>  $events
     */
    public function events(array $events): static
    {
        return $this->state(fn () => [
            'events' => array_map(fn (WebhookEvent $event) => $event->value, $events),
        ]);
    }

    public function withoutSecret(): static
    {
        return $this->state(fn () => ['secret' => null]);
    }

    public function disabled(): static
    {
        return $this->state(fn () => ['enabled' => false]);
    }
}
