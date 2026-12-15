<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class TournamentLiveUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly string $eventName,
        public readonly string $eventId,
        public readonly int $tournamentId,
        public readonly int $matchId,
        public readonly int $revision,
        public readonly array $fixture,
    ) {}

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel("tournament.{$this->tournamentId}"),
            new PrivateChannel("match.{$this->matchId}"),
        ];
    }

    public function broadcastAs(): string
    {
        return $this->eventName;
    }

    public function broadcastWith(): array
    {
        return [
            'event_id' => $this->eventId,
            'tournament_id' => $this->tournamentId,
            'match_id' => $this->matchId,
            'revision' => $this->revision,
            'fixture' => $this->fixture,
        ];
    }
}
