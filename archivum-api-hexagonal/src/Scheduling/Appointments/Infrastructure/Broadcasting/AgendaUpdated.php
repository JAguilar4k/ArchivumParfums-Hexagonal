<?php

declare(strict_types=1);

namespace Src\Scheduling\Appointments\Infrastructure\Broadcasting;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;

/** What Reverb sends to the agenda: the change and the appointment as the staff reads it, without contact data. */
final readonly class AgendaUpdated implements ShouldBroadcast
{
    public const string NAME = 'agenda.actualizada';

    /** @param array<string, mixed> $appointment */
    public function __construct(
        public string $businessId,
        public string $memberId,
        public string $change,
        public array $appointment,
    ) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel("business.{$this->businessId}.agenda"),
            new PrivateChannel("member.{$this->memberId}.agenda"),
        ];
    }

    public function broadcastAs(): string
    {
        return self::NAME;
    }

    /** @return array{tipo: string, cita: array<string, mixed>} */
    public function broadcastWith(): array
    {
        return ['tipo' => $this->change, 'cita' => $this->appointment];
    }
}
